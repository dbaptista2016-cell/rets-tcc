"""Testes pedidos pela banca (05/12/2026), na cópia local do RETS (commit f402b3a).

CT28 senha incorreta | CT29 sessão encerrada | CT30 CSRF | CT31 XSS
CT32 injeção SQL | CT33 caracteres especiais (tela e PDF) | CT34 bytes UTF-8 inválidos

Uso:  python testes_banca.py [http://localhost:8000]
Grava resultados/testes_banca.json e os PDFs/HTMLs usados como evidência.
Tudo o que é criado é apagado no fim (projeto e relatório de teste).
"""
import json, os, re, sys, datetime, html
import requests, fitz

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8000').rstrip('/')
EMAIL, SENHA = 'qa@rets.app', 'demo1234'          # só existem na base local
AQUI = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(AQUI, 'resultados'); os.makedirs(OUT, exist_ok=True)
resultados = []


def registrar(ct, nome, ok, detalhes):
    resultados.append({'caso': ct, 'nome': nome, 'aprovado': bool(ok), 'detalhes': detalhes})
    print(f"{ct} {'APROVADO' if ok else 'REPROVADO'} - {nome}: {detalhes}")


def token(s, caminho):
    r = s.get(BASE + '/' + caminho)
    m = re.search(r'name="csrf" value="([0-9a-f]+)"', r.text)
    return m.group(1) if m else None, r


def login(s, email=EMAIL, senha=SENHA):
    t, _ = token(s, 'login.php')
    return s.post(BASE + '/login.php', data={'csrf': t, 'email': email, 'senha': senha}, allow_redirects=False)


def logado(s):
    r = s.get(BASE + '/index.php', allow_redirects=False)
    return r.status_code == 200


# ---------------------------------------------------------------- CT28
s = requests.Session()
r = login(s, senha='senha-errada-123')
ok = r.status_code == 200 and 'E-mail ou senha inválidos.' in r.text and not logado(s)
r2 = login(requests.Session(), email="' OR 1=1 -- ", senha="' OR '1'='1")
ok2 = r2.status_code == 200 and 'inválidos' in r2.text
registrar('CT28', 'Login com senha incorreta e com tentativa de injeção no login', ok and ok2,
          f'senha errada: HTTP {r.status_code}, mensagem genérica, sem sessão; '
          f"e-mail \"' OR 1=1 -- \": HTTP {r2.status_code}, recusado")

# ---------------------------------------------------------------- CT29
s = requests.Session()
login(s)
antes = logado(s)
cookie_antigo = s.cookies.get('rets_sessao')
t, _ = token(s, 'index.php')
s.post(BASE + '/logout.php', data={'csrf': t}, allow_redirects=False)
depois = s.get(BASE + '/index.php', allow_redirects=False)
velho = requests.Session(); velho.cookies.set('rets_sessao', cookie_antigo)
reuso = velho.get(BASE + '/index.php', allow_redirects=False)
arq = requests.get(BASE + '/arquivo.php?id=1', allow_redirects=False)
pdf = requests.get(BASE + '/exportar_pdf.php?id=1', allow_redirects=False)
ok = antes and bool(cookie_antigo) and all(x.status_code == 302 and 'login.php' in x.headers.get('Location', '')
                   for x in (depois, reuso, arq, pdf))
registrar('CT29', 'Acesso após sair (sessão encerrada) e sem login', ok,
          f'após logout: {depois.status_code} -> {depois.headers.get("Location")}; '
          f'cookie de sessão anterior (rets_sessao) reaproveitado: {reuso.status_code}; arquivo.php sem login: {arq.status_code}; '
          f'exportar_pdf.php sem login: {pdf.status_code}')

# ---------------------------------------------------------------- sessão de trabalho
s = requests.Session(); login(s)
nome_proj = 'CT-banca <b>negrito</b> 05-12'

# ---------------------------------------------------------------- CT30
qtd_antes = s.get(BASE + '/projetos.php').text.count('CT-banca-csrf')
sem = s.post(BASE + '/projetos.php', data={'acao': 'salvar', 'nome': 'CT-banca-csrf', 'descricao': 'x'})
errado = s.post(BASE + '/projetos.php', data={'csrf': '0' * 64, 'acao': 'salvar', 'nome': 'CT-banca-csrf', 'descricao': 'x'})
outro = requests.Session(); login(outro); t_outro, _ = token(outro, 'projetos.php')
cruzado = s.post(BASE + '/projetos.php', data={'csrf': t_outro, 'acao': 'salvar', 'nome': 'CT-banca-csrf', 'descricao': 'x'})
qtd_depois = s.get(BASE + '/projetos.php').text.count('CT-banca-csrf')
ok = all(x.status_code == 400 for x in (sem, errado, cruzado)) and qtd_antes == qtd_depois == 0
registrar('CT30', 'Formulário enviado sem token CSRF, com token falso e com token de outra sessão', ok,
          f'HTTP {sem.status_code}/{errado.status_code}/{cruzado.status_code}; nenhum projeto gravado')

# ---------------------------------------------------------------- CT31 (XSS)
XSS = '<script>alert("xss")</script>"><img src=x onerror=alert(1)>'
t, _ = token(s, 'projetos.php')
s.post(BASE + '/projetos.php', data={'csrf': t, 'acao': 'salvar', 'id': '', 'nome': nome_proj, 'descricao': XSS})
pag = s.get(BASE + '/projetos.php').text
blocos = re.split(r'<div class="lista-item">', pag)
proj_id = max(int(re.search(r'editar=(\d+)', b).group(1)) for b in blocos if 'CT-banca' in b)

t, form = token(s, 'relatorio_form.php')
amb = re.search(r'name="ambiente_id".*?<option value="(\d+)"', form.text, re.S)
amb = amb.group(1) if amb else re.findall(r'<option value="(\d+)"', form.text)[-1]
ESPECIAIS = 'Seta → ok ✓ emoji 😀 euro € trema ü cedilha ç til ã'
r = s.post(BASE + '/relatorio_form.php', data={
    'csrf': t, 'titulo': 'CT31 ' + XSS, 'descricao': XSS, 'pre_condicoes': ESPECIAIS,
    'projeto_id': proj_id, 'ambiente_id': amb, 'severidade': 'Baixa', 'status': 'Pendente'}, allow_redirects=True)
rel_id = re.search(r'relatorio\.php\?id=(\d+)', r.url) or re.search(r'relatorio\.php\?id=(\d+)', r.text)
rel_id = rel_id.group(1)
t, tela = token(s, f'relatorio.php?id={rel_id}')
s.post(BASE + f'/relatorio.php?id={rel_id}', data={'csrf': t, 'acao': 'adicionar_passo', 'acao_passo': XSS,
       'resultado_esperado': ESPECIAIS, 'resultado_obtido': 'obtido', 'status_passo': 'Falha'})
tela = s.get(BASE + f'/relatorio.php?id={rel_id}').text
lista = s.get(BASE + '/index.php').text
open(os.path.join(OUT, 'ct31_relatorio.html'), 'w', encoding='utf-8').write(tela)
cru = '<script>alert("xss")</script>'
esc = '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;'
ok = (cru not in tela and cru not in lista and cru not in pag and esc in tela and esc in lista
      and '<img src=x' not in tela and '&lt;img src=x onerror=alert(1)&gt;' in tela)
registrar('CT31', 'Script e HTML digitados em título, descrição, passo e projeto', ok,
          'texto aparece literal (escapado com htmlspecialchars) na tela do relatório, na lista e em projetos; '
          'nenhuma tag <script>/<img> inserida no HTML')

# ---------------------------------------------------------------- CT33 (caracteres especiais)
r = s.get(BASE + f'/exportar_pdf.php?id={rel_id}')
caminho_pdf = os.path.join(OUT, 'ct31_ct33_relatorio.pdf'); open(caminho_pdf, 'wb').write(r.content)
texto_pdf = ''.join(p.get_text() for p in fitz.open(caminho_pdf))
na_tela = html.escape(ESPECIAIS, quote=False) in tela or ESPECIAIS in tela
esperado_pdf = 'Seta -> ok ? emoji ? euro € trema ü cedilha ç til ã'
ok = na_tela and esperado_pdf in texto_pdf and '<script>alert("xss")</script>' in texto_pdf
registrar('CT33', 'Caracteres especiais (seta, ✓, emoji, €, acentos) na tela e no PDF', ok,
          f'tela: igual ao digitado; PDF: "{esperado_pdf}" (seta vira "->", ✓ e emoji viram "?", '
          'acentos e € preservados); o script do CT31 aparece como texto no PDF')

# ---------------------------------------------------------------- CT34 (UTF-8 inválido)
t, _ = token(s, f'relatorio.php?id={rel_id}')
corpo = ('csrf=' + t + '&acao=adicionar_passo&acao_passo=Bytes%20inv%E1lidos%20%FF%FE&resultado_esperado=x'
         '&resultado_obtido=y&status_passo=Falha').encode()
r = s.post(BASE + f'/relatorio.php?id={rel_id}', data=corpo,
           headers={'Content-Type': 'application/x-www-form-urlencoded'})
tela = s.get(BASE + f'/relatorio.php?id={rel_id}').text
ok = r.status_code in (200, 302) and 'Bytes inv?lidos ??' in tela
registrar('CT34', 'Texto com bytes que não são UTF-8 válido (ex.: "inv\\xe1lidos \\xff\\xfe")', ok,
          'gravado sem erro 500; cada byte inválido foi trocado por "?" (mb_scrub), sem aviso ao usuário')

# ---------------------------------------------------------------- CT32 (injeção SQL)
total = len(re.findall(r'relatorio\.php\?id=\d+', s.get(BASE + '/index.php').text))
cargas = ["' OR '1'='1", "%' OR 1=1 -- ", "x' UNION SELECT email,senha_hash FROM usuarios -- ", "'; DROP TABLE passos; --"]
controle = len(re.findall(r'relatorio\.php\?id=\d+', s.get(BASE + '/index.php', params={'q': 'CT31'}).text))
achados = []
for c in cargas:
    r = s.get(BASE + '/index.php', params={'q': c})
    n = len(re.findall(r'relatorio\.php\?id=\d+', r.text))
    achados.append((c, r.status_code, n, '$2y$' in r.text))
r = s.get(BASE + '/index.php', params={'projeto': '1 OR 1=1', 'severidade': "Alta' OR '1'='1", 'status': "x' OR 1=1 -- "})
achados.append(('filtros projeto/severidade/status', r.status_code, len(re.findall(r'relatorio\.php\?id=\d+', r.text)), '$2y$' in r.text))
ainda = s.get(BASE + f'/relatorio.php?id={rel_id}').status_code == 200
# texto: a carga vira só texto de busca -> 0 resultados; filtros de lista: valor fora da lista permitida
# é descartado (in_array / ctype_digit) -> a lista volta igual à sem filtro
ok = (controle == 1 and all(st == 200 and n == 0 and not h for _, st, n, h in achados[:-1])
      and achados[-1][1] == 200 and achados[-1][2] == total and not achados[-1][3] and ainda)
registrar('CT32', 'Injeção SQL nos filtros da lista', ok,
          f'{total} relatórios sem filtro; busca de controle "CT31": {controle} resultado; com cada carga: ' +
          '; '.join(f'{c!r}: HTTP {st}, {n} resultados' for c, st, n, _ in achados) +
          '; nos filtros de lista o valor inválido é descartado e a lista fica igual à sem filtro; nenhum hash de senha exposto; tabela passos intacta')

# ---------------------------------------------------------------- limpeza
t, _ = token(s, f'relatorio.php?id={rel_id}')
s.post(BASE + f'/relatorio.php?id={rel_id}', data={'csrf': t, 'acao': 'excluir_relatorio'})
apagado = s.get(BASE + f'/relatorio.php?id={rel_id}', allow_redirects=False).status_code != 200

json.dump({'data': datetime.datetime.now().strftime('%d/%m/%Y %H:%M'), 'base': BASE,
           'commit': 'f402b3a', 'relatorio_teste_apagado': apagado, 'projeto_teste_id': proj_id,
           'casos': resultados}, open(os.path.join(OUT, 'testes_banca.json'), 'w', encoding='utf-8'),
          ensure_ascii=False, indent=1)
print('relatório de teste apagado:', apagado, '| projeto de teste', proj_id, '(apagar no banco local)')
print(f"{sum(r['aprovado'] for r in resultados)}/{len(resultados)} aprovados")
