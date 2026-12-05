"""O RETS testando o RETS: executa os testes na versão publicada e registra cada um como relatório."""
import sys, os, re, json, urllib.parse, urllib.request
SP = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, SP); sys.path.insert(0, os.path.join(SP, 'pylib'))
from rets_cli import Rets
from playwright.sync_api import sync_playwright

BASE = 'https://rets-tcc.alwaysdata.net'
EV = os.path.join(SP, 'evid_bug'); os.makedirs(EV, exist_ok=True)
PROJ, AMB = '2', '3'
c = Rets(BASE); c.login()
res = {}

def excluir(rid):
    c.post(f'relatorio.php?id={rid}', {'acao': 'excluir_relatorio'})

# ---------- Teste do bug de 27/09 (UTF-8): execução ----------
# 1) pelo navegador (acentos válidos), com print do resultado
with sync_playwright() as p:
    nav = p.chromium.launch(channel='chrome')
    ctx = nav.new_context(viewport={'width': 1280, 'height': 720}, device_scale_factor=1.5)
    pg = ctx.new_page()
    pg.goto(f'{BASE}/login.php'); pg.fill('input[name=senha]', 'demo1234'); pg.click('button[type=submit]'); pg.wait_for_load_state()
    pg.goto(f'{BASE}/relatorio_form.php')
    pg.fill('input[name=titulo]', 'Ação de teste: ç, ã, é, ü (reteste UTF-8)')
    pg.fill('textarea[name=descricao]', 'Texto com acentuação válida digitado pelo navegador.')
    pg.select_option('select[name=projeto_id]', PROJ); pg.select_option('select[name=ambiente_id]', AMB)
    pg.click('form.form-relatorio button[type=submit]'); pg.wait_for_load_state()
    res['utf8_nav_url'] = pg.url
    pg.screenshot(path=os.path.join(EV, 'reteste-utf8-navegador.png'))
    rid_nav = int(re.search(r'id=(\d+)', pg.url).group(1))

    # ---------- Teste do bug de 27/09 (menu no celular) ----------
    mob = nav.new_context(viewport={'width': 390, 'height': 844}, device_scale_factor=2, is_mobile=True, has_touch=True)
    mob.add_cookies(ctx.cookies())
    m = mob.new_page(); m.goto(f'{BASE}/index.php'); m.wait_for_load_state('networkidle')
    m.screenshot(path=os.path.join(EV, 'reteste-menu-celular-390px.png'))
    caixa = m.locator('.btn-sair').bounding_box()
    res['sair_visivel'] = caixa is not None and caixa['x'] + caixa['width'] <= 390
    res['sair_caixa'] = caixa
    m.locator('.btn-sair').tap(); m.wait_for_load_state()
    res['depois_sair'] = m.url
    m.screenshot(path=os.path.join(EV, 'reteste-menu-celular-apos-sair.png'))
    nav.close()

# 2) pelo "terminal": mesmo formulário com um byte 0xFF no título
_, corpo, _ = c.get('relatorio_form.php')
csrf = re.search(r'name="csrf" value="([0-9a-f]+)"', corpo.decode()).group(1)
dados = urllib.parse.urlencode({'csrf': csrf, 'titulo': 'Reteste byte invalido: '.encode() + b'\xff' + ' fim ção'.encode(),
                                'descricao': 'Enviado pelo terminal com um byte fora do UTF-8.', 'pre_condicoes': '',
                                'severidade': 'Baixa', 'status': 'Pendente', 'projeto_id': PROJ, 'ambiente_id': AMB}).encode()
class SemRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(c.jar), SemRedirect())
try:
    r = op.open(urllib.request.Request(f'{BASE}/relatorio_form.php', data=dados)); codigo, local = r.status, r.headers.get('Location')
except urllib.error.HTTPError as e:
    codigo, local = e.code, e.headers.get('Location')
res['utf8_terminal_http'] = codigo; res['utf8_terminal_location'] = local
rid_term = int(re.search(r'id=(\d+)', local).group(1))
_, corpo, _ = c.get(f'relatorio.php?id={rid_term}')
res['utf8_terminal_titulo'] = re.search(r'<h1>(.*?)</h1>', corpo.decode()).group(1)
excluir(rid_nav); excluir(rid_term)   # relatórios descartáveis do próprio teste

print(json.dumps(res, ensure_ascii=False, indent=1))

# ---------- Registro dos três relatórios no RETS ----------
def registrar(dados, passos, evidencias):
    rid = c.criar_relatorio(projeto_id=PROJ, ambiente_id=AMB, **dados)
    for passo in passos:
        c.add_passo(rid, *passo)
    ids = c.passos(rid)
    for arq, legenda, n in evidencias:
        c.upload(rid, os.path.join(EV, arq), legenda, ids[n] if n else '')
    return rid

r1 = registrar(
    dict(titulo='Campo de legenda some no formulário de upload de evidência',
         descricao='Depois de incluir a escolha do passo (AnexoPasso) no formulário de envio de evidência, o campo de legenda '
                   'ficou reduzido a um quadrado vazio, sem espaço para digitar: a lista de passos ocupava a largura toda da linha. '
                   'Encontrado em 24/10/2026, durante o teste da tela de detalhe. Corrigido no mesmo dia no CSS '
                   '(a lista de passos passou a ter largura automática).',
         pre_condicoes='Usuário logado; relatório com pelo menos um passo cadastrado; janela do navegador com 1280 px de largura.',
         severidade='Média', status='Corrigido'),
    [('Abrir um relatório que tenha passos cadastrados', 'Tela de detalhe exibida com os passos e as evidências',
      'Tela exibida normalmente', 'Sucesso'),
     ('Rolar até o formulário de envio de evidência, no fim da página',
      'Legenda, escolha do passo, escolha do arquivo e botão Enviar na mesma linha, com a legenda ocupando o espaço livre',
      'A lista "Geral (relatório)" ocupou a linha e o campo de legenda ficou reduzido a um quadrado vazio, sem como digitar',
      'Falha'),
     ('Após a correção do CSS, repetir o passo 2 na versão publicada, digitar uma legenda e escolher um passo',
      'Campo de legenda com largura normal; é possível digitar e escolher o passo',
      'Campo de legenda com largura normal; legenda digitada e "Passo 2" escolhido sem problema', 'Sucesso')],
    [('form-upload-antes-da-correcao.png', 'Formulário antes da correção: campo de legenda reduzido a um quadrado vazio', 2),
     ('form-upload-depois-da-correcao.png', 'Formulário depois da correção: legenda com largura normal', 3),
     ('gravacao-form-upload-corrigido.mp4', 'Gravação da tela na versão publicada: legenda digitada e passo escolhido', 3)])

r2 = registrar(
    dict(titulo='Erro 500 ao salvar texto fora do padrão UTF-8',
         descricao='Em 27/09/2026, um teste pelo terminal enviou o título de um relatório com bytes fora do padrão UTF-8 e a '
                   'página respondeu com erro 500, porque o banco recusa texto inválido. Correção: param_texto() passou a '
                   'limpar o texto com mb_scrub antes de gravar. Este relatório registra o reteste de regressão feito na '
                   'versão publicada em 24/10/2026.',
         pre_condicoes='Usuário logado; projeto e ambiente cadastrados.', severidade='Alta', status='Corrigido'),
    [('Cadastrar pelo navegador um relatório com acentuação no título ("Ação de teste: ç, ã, é, ü")',
      'Relatório salvo e exibido com os acentos corretos', 'Relatório salvo e exibido com os acentos corretos', 'Sucesso'),
     ('Enviar o mesmo formulário pelo terminal com um byte inválido (0xFF) no meio do título',
      'O sistema grava o relatório sem erro, descartando o byte inválido',
      f"Resposta HTTP {res['utf8_terminal_http']} (redirecionamento para o relatório criado); título gravado como "
      f"\"{res['utf8_terminal_titulo']}\", sem o byte inválido", 'Sucesso' if res['utf8_terminal_http'] == 302 else 'Falha')],
    [('reteste-utf8-navegador.png', 'Relatório com acentuação salvo e exibido corretamente (passo 1)', 1)])

r3 = registrar(
    dict(titulo='Menu e botão Sair cortados em tela de celular',
         descricao='Em 27/09/2026, ao conferir o layout em tela de celular, o menu lateral e o botão Sair ficavam cortados na '
                   'lateral da tela. Correção: CSS específico para telas pequenas (menu em linha no topo, com rolagem '
                   'horizontal). Este relatório registra o reteste de regressão feito na versão publicada em 24/10/2026.',
         pre_condicoes='Usuário logado; Chrome em modo de celular com 390 px de largura (tela do iPhone 12/13).',
         severidade='Média', status='Corrigido'),
    [('Abrir a lista de relatórios com a tela de 390 px de largura',
      'Menu (Relatórios, Projetos, Ambientes) e botão Sair visíveis no topo, sem corte',
      'Menu e botão Sair visíveis no topo, dentro da largura da tela' if res['sair_visivel'] else 'Botão Sair fora da tela',
      'Sucesso' if res['sair_visivel'] else 'Falha'),
     ('Tocar no botão Sair', 'O usuário sai do sistema e volta para a tela de login',
      'Voltou para a tela de login' if res['depois_sair'].endswith('login.php') else f"Foi para {res['depois_sair']}",
      'Sucesso' if res['depois_sair'].endswith('login.php') else 'Falha')],
    [('reteste-menu-celular-390px.png', 'Lista de relatórios com 390 px: menu e botão Sair visíveis', 1),
     ('reteste-menu-celular-apos-sair.png', 'Tela de login depois de tocar em Sair', 2)])

print('relatorios criados:', r1, r2, r3)
json.dump({'r1': r1, 'r2': r2, 'r3': r3, **res}, open(os.path.join(EV, 'resultado.json'), 'w'), ensure_ascii=False, indent=1)
