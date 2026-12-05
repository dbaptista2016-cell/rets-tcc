"""Prints das telas do RETS na versão publicada (base limpa), pelo Chrome.
Senha lida da variável de ambiente RETS_SENHA (não fica no script)."""
import os, sys
from playwright.sync_api import sync_playwright

BASE = 'https://rets-tcc.alwaysdata.net'
SAIDA = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'prints')
SENHA = os.environ['RETS_SENHA']
TELAS = [  # caminho, arquivo, largura, altura, página inteira
    ('index.php', 'lista.png', 1366, 768, True),
    ('index.php?projeto=2', 'lista-projeto-rets.png', 1366, 768, True),
    ('projetos.php', 'projetos.png', 1366, 768, True),
    ('relatorio_form.php', 'novo-relatorio.png', 1366, 768, True),
    ('relatorio.php?id=6', 'detalhe-relatorio-6.png', 1366, 768, True),
]
with sync_playwright() as p:
    nav = p.chromium.launch(channel='chrome')
    ctx = nav.new_context(device_scale_factor=1.5)
    pg = ctx.new_page()
    pg.goto(f'{BASE}/login.php')
    pg.fill('input[name=email]', 'qa@rets.app'); pg.fill('input[name=senha]', SENHA)
    pg.click('button[type=submit]'); pg.wait_for_load_state()
    assert 'login.php' not in pg.url, 'login falhou'
    for caminho, arq, w, h, full in TELAS:
        pg.set_viewport_size({'width': w, 'height': h})
        pg.goto(f'{BASE}/{caminho}'); pg.wait_for_load_state('networkidle')
        pg.screenshot(path=os.path.join(SAIDA, arq), full_page=full)
        print(arq, pg.url)
    # recusa de upload: arquivo de texto com extensão .png (não é gravado)
    falso = os.path.join(SAIDA, 'texto-renomeado.png')
    open(falso, 'w', encoding='utf-8').write('Este arquivo é texto, não imagem.\n')
    pg.goto(f'{BASE}/relatorio.php?id=6'); pg.wait_for_load_state('networkidle')
    pg.set_input_files('input[name=arquivo]', falso)
    pg.fill('input[name=legenda]', 'Teste de recusa: texto renomeado para .png')
    with pg.expect_navigation():
        pg.click('form.form-evidencia button[type=submit]')
    pg.wait_for_load_state('networkidle')
    msg = pg.locator('.flash').first.inner_text()
    print('mensagem:', msg)
    pg.locator('.form-evidencia').scroll_into_view_if_needed()
    pg.screenshot(path=os.path.join(SAIDA, 'recusa-upload.png'), full_page=True)
    os.remove(falso)
    nav.close()
