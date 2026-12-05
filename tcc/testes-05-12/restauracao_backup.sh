#!/bin/bash
# Teste de restauração do backup (pedido da banca, 05/12/2026).
#  1. faz um backup novo da hospedagem com deploy/backup.sh (só leitura no servidor);
#  2. restaura o banco em uma base separada (rets_restauro) do MariaDB local e o storage
#     em uma pasta temporária;
#  3. compara a contagem de linhas de cada tabela e o MD5 de cada arquivo de evidência
#     com a versão publicada;
#  4. sobe uma cópia do RETS apontando para a base restaurada e exporta o PDF do relatório 6.
# Ao fim, a base e a pasta temporárias são apagadas. Saída em resultados/restauracao.txt
set -e
AQUI="$(cd "$(dirname "$0")" && pwd)"
RETS="$HOME/RETS-PHP"
MARIA="/c/mariadb/mariadb-11.8.9-winx64/bin"
PHP="/c/xampp/php/php.exe"
SRV="rets-tcc@ssh-rets-tcc.alwaysdata.net"; CH="$HOME/.ssh/alwaysdata_rets"
TMP="$(mktemp -d)"; OUT="$AQUI/resultados/restauracao.txt"
exec > >(tee "$OUT") 2>&1
echo "Teste de restauração — $(date '+%d/%m/%Y %H:%M') — commit $(git -C "$RETS" rev-parse --short HEAD)"

echo "== 1. backup"
bash "$RETS/deploy/backup.sh"
B="$HOME/RETS-backups/$(date +%Y-%m-%d)"

TABELAS="usuarios projetos ambientes relatorios passos evidencias"
CONTA="SELECT 'usuarios',COUNT(*) FROM usuarios UNION ALL SELECT 'projetos',COUNT(*) FROM projetos UNION ALL SELECT 'ambientes',COUNT(*) FROM ambientes UNION ALL SELECT 'relatorios',COUNT(*) FROM relatorios UNION ALL SELECT 'passos',COUNT(*) FROM passos UNION ALL SELECT 'evidencias',COUNT(*) FROM evidencias"

echo "== 2. produção"
ssh -i "$CH" "$SRV" "cd ~/rets
  eval \"\$(php -r '\$c=(require \"app/config.local.php\")[\"db\"]; printf(\"H=%s; U=%s; N=%s; export MYSQL_PWD=%s\", ...array_map(\"escapeshellarg\", [\$c[\"host\"],\$c[\"usuario\"],\$c[\"nome\"],\$c[\"senha\"]]));')\"
  mysql -h \"\$H\" -u \"\$U\" -N -e \"$CONTA\" \"\$N\"" > "$TMP/prod_contagem.txt"
ssh -i "$CH" "$SRV" 'cd ~/rets/storage/evidencias && find . -type f ! -name .gitkeep -exec md5sum {} + | sort -k2' > "$TMP/prod_md5.txt"

echo "== 3. restauração"
"$MARIA/mariadb.exe" -u root -e "DROP DATABASE IF EXISTS rets_restauro; CREATE DATABASE rets_restauro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
gunzip -c "$B/banco.sql.gz" | "$MARIA/mariadb.exe" -u root rets_restauro
mkdir -p "$TMP/app" && git -C "$RETS" archive HEAD | tar -x -C "$TMP/app"
tar -xzf "$B/storage.tar.gz" -C "$TMP/app"
"$MARIA/mariadb.exe" -u root -N rets_restauro -e "$CONTA" > "$TMP/rest_contagem.txt"
(cd "$TMP/app/storage/evidencias" && find . -type f ! -name .gitkeep -exec md5sum {} + | tr -d '*' | sort -k2) > "$TMP/rest_md5.txt"   # Git Bash marca binário com "*"

echo "-- contagem por tabela (produção | restaurado)"
paste "$TMP/prod_contagem.txt" "$TMP/rest_contagem.txt" | tr -d '\r'
diff <(tr -d '\r' < "$TMP/prod_contagem.txt") <(tr -d '\r' < "$TMP/rest_contagem.txt") && echo "contagens: IGUAIS"
echo "-- arquivos de evidência: $(wc -l < "$TMP/prod_md5.txt") na produção, $(wc -l < "$TMP/rest_md5.txt") restaurados"
norm() { tr -d '\r*' < "$1" | awk '{print $1, $2}' | sort -k2; }   # mesmo formato nos dois lados
diff <(norm "$TMP/prod_md5.txt") <(norm "$TMP/rest_md5.txt") && echo "MD5 de todos os arquivos: IGUAIS"

echo "== 4. RETS sobre a cópia restaurada"
cat > "$TMP/app/app/config.local.php" <<'PHP'
<?php return ['db' => ['nome' => 'rets_restauro', 'usuario' => 'root', 'senha' => '']];
PHP
SENHA_TMP=$("$PHP" "$TMP/app/database/criar_usuario.php" "Teste de restauração" restauracao@teste.local | grep -o -E 'Senha: *[^ ]+' | sed 's/Senha: *//')
"$PHP" -S localhost:8001 -t "$TMP/app/public" >/dev/null 2>&1 & PID=$!
sleep 2
PYTHONIOENCODING=utf-8 python -I - "$SENHA_TMP" "$AQUI/resultados/restauracao_relatorio6.pdf" <<'PY'
import sys, re, requests, fitz
senha, saida = sys.argv[1], sys.argv[2]
s = requests.Session(); B = 'http://localhost:8001'
t = re.search(r'name="csrf" value="(\w+)"', s.get(B + '/login.php').text).group(1)
s.post(B + '/login.php', data={'csrf': t, 'email': 'restauracao@teste.local', 'senha': senha})
r = s.get(B + '/exportar_pdf.php?id=6')
open(saida, 'wb').write(r.content)
d = fitz.open(saida); txt = ''.join(p.get_text() for p in d)
imgs = sum(len(p.get_images()) for p in d)
print(f'PDF do relatório 6 exportado da cópia restaurada: HTTP {r.status_code}, {len(d)} páginas, {imgs} imagens')
print('título presente:', 'Campo de legenda some' in txt)
PY
kill $PID 2>/dev/null || true

"$MARIA/mariadb.exe" -u root -e "DROP DATABASE rets_restauro;"
rm -rf "$TMP"
echo "Base rets_restauro e pasta temporária apagadas."
