#!/bin/bash
# Roda NO SEU COMPUTADOR (Git Bash), uma vez por semana: copia o banco
# (mysqldump) e a pasta storage da hospedagem alwaysdata para fora dela e
# mostra quanto do 1 GB do plano Free já está em uso (anotar no diário).
#
#     bash deploy/backup.sh            -> salva em ~/RETS-backups/AAAA-MM-DD/
set -e

SERVIDOR="rets-tcc@ssh-rets-tcc.alwaysdata.net"
CHAVE="$HOME/.ssh/alwaysdata_rets"
DESTINO="$HOME/RETS-backups/$(date +%Y-%m-%d)"
mkdir -p "$DESTINO"

# A senha do banco é lida do config.local.php do próprio servidor e passada ao
# mysqldump por variável de ambiente: não aparece na linha de comando nem aqui.
echo "Exportando o banco..."
ssh -i "$CHAVE" "$SERVIDOR" '
    cd ~/rets
    eval "$(php -r "\$c = (require \"app/config.local.php\")[\"db\"];
        printf(\"H=%s; U=%s; N=%s; export MYSQL_PWD=%s\", ...array_map(\"escapeshellarg\", [\$c[\"host\"], \$c[\"usuario\"], \$c[\"nome\"], \$c[\"senha\"]]));")"
    mysqldump -h "$H" -u "$U" --single-transaction --routines "$N"
' | gzip > "$DESTINO/banco.sql.gz"

echo "Copiando storage/evidencias..."
ssh -i "$CHAVE" "$SERVIDOR" 'tar -C ~/rets -czf - storage' > "$DESTINO/storage.tar.gz"

echo "Uso do espaço na hospedagem:"
ssh -i "$CHAVE" "$SERVIDOR" '
    cd ~/rets
    eval "$(php -r "\$c = (require \"app/config.local.php\")[\"db\"];
        printf(\"H=%s; U=%s; N=%s; export MYSQL_PWD=%s\", ...array_map(\"escapeshellarg\", [\$c[\"host\"], \$c[\"usuario\"], \$c[\"nome\"], \$c[\"senha\"]]));")"
    echo "  arquivos (home): $(du -sh ~ 2>/dev/null | cut -f1)"
    echo "  evidencias:      $(du -sh ~/rets/storage/evidencias | cut -f1)"
    mysql -h "$H" -u "$U" -N -e "SELECT CONCAT(\"  banco:           \", ROUND(SUM(data_length + index_length) / 1048576, 1), \"M\") FROM information_schema.tables WHERE table_schema = DATABASE()" "$N"
'
echo "Backup salvo em $DESTINO:"
ls -lh "$DESTINO"
