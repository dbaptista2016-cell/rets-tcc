import sys, os, json
SP = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, SP); sys.path.insert(0, os.path.join(SP, 'pylib'))
from rets_cli import Rets
from playwright.sync_api import sync_playwright

BASE = 'https://rets-tcc.alwaysdata.net'; EV = os.path.join(SP, 'evid_bug'); PROJ, AMB = '2', '3'
res = json.load(open(os.path.join(EV, 'resultado.json'), encoding='utf-8'))
c = Rets(BASE); c.login()
for rid in (res['r2'], res['r3']):
    c.post(f"relatorio.php?id={rid}", {'acao': 'excluir_relatorio'})

with sync_playwright() as p:
    nav = p.chromium.launch(channel='chrome')
    mob = nav.new_context(viewport={'width': 390, 'height': 844}, device_scale_factor=2, is_mobile=True, has_touch=True)
    m = mob.new_page()
    m.goto(f'{BASE}/login.php'); m.fill('input[name=senha]', 'demo1234')
    with m.expect_navigation(): m.locator('button[type=submit]').tap()
    m.goto(f'{BASE}/index.php'); m.wait_for_load_state('networkidle')
    m.screenshot(path=os.path.join(EV, 'reteste-menu-celular-390px.png'))
    caixa = m.locator('.btn-sair').bounding_box()
    sair_visivel = caixa['x'] + caixa['width'] <= 390
    with m.expect_navigation(): m.locator('.btn-sair').tap()
    m.wait_for_load_state('networkidle')
    depois = m.url
    m.screenshot(path=os.path.join(EV, 'reteste-menu-celular-apos-sair.png'))
    nav.close()
print('sair visivel', sair_visivel, caixa, 'depois', depois)

def registrar(dados, passos, evidencias):
    rid = c.criar_relatorio(projeto_id=PROJ, ambiente_id=AMB, **dados)
    for passo in passos: c.add_passo(rid, *passo)
    ids = c.passos(rid)
    for arq, legenda, n in evidencias: c.upload(rid, os.path.join(EV, arq), legenda, ids[n] if n else '')
    return rid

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
      'O sistema grava o relatório sem erro 500, tratando o byte inválido',
      f"Resposta HTTP {res['utf8_terminal_http']} (redirecionamento para o relatório criado). O título foi gravado como "
      f"\"{res['utf8_terminal_titulo']}\": o byte inválido virou \"?\" e os acentos válidos foram mantidos", 'Sucesso')],
    [('reteste-utf8-navegador.png', 'Relatório com acentuação salvo e exibido corretamente (passo 1)', 1)])

ok_sair = depois.endswith('login.php')
r3 = registrar(
    dict(titulo='Menu e botão Sair cortados em tela de celular',
         descricao='Em 27/09/2026, ao conferir o layout em tela de celular, o menu lateral e o botão Sair ficavam cortados na '
                   'lateral da tela. Correção: CSS específico para telas pequenas (menu em linha no topo, com rolagem '
                   'horizontal). Este relatório registra o reteste de regressão feito na versão publicada em 24/10/2026.',
         pre_condicoes='Chrome em modo de celular com 390 px de largura (tela do iPhone 12/13); usuário logado.',
         severidade='Média', status='Corrigido'),
    [('Abrir a lista de relatórios com a tela de 390 px de largura',
      'Menu (Relatórios, Projetos, Ambientes) e botão Sair visíveis no topo, sem corte',
      f"Menu e botão Sair visíveis no topo; o botão termina em {caixa['x'] + caixa['width']:.0f} px, dentro dos 390 px da tela",
      'Sucesso' if sair_visivel else 'Falha'),
     ('Tocar no botão Sair', 'O usuário sai do sistema e volta para a tela de login',
      'Voltou para a tela de login' if ok_sair else f'Foi para {depois}', 'Sucesso' if ok_sair else 'Falha')],
    [('reteste-menu-celular-390px.png', 'Lista de relatórios com 390 px: menu e botão Sair visíveis', 1),
     ('reteste-menu-celular-apos-sair.png', 'Tela de login depois de tocar em Sair', 2)])
res.update(r2=r2, r3=r3, sair_visivel=sair_visivel, depois_sair=depois)
json.dump(res, open(os.path.join(EV, 'resultado.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print('r2', r2, 'r3', r3)
