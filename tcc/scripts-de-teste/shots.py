"""Prints das telas do RETS: python shots.py BASE SAIDA 'caminho|arquivo|largura|altura|full' ...
largura/altura = viewport; full = 1 para página inteira. Caminho com prefixo '!' = sem login."""
import sys, os
sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), 'pylib'))
from playwright.sync_api import sync_playwright

base, saida, *itens = sys.argv[1:]
os.makedirs(saida, exist_ok=True)
with sync_playwright() as p:
    nav = p.chromium.launch(channel='chrome')
    logado = nav.new_context(device_scale_factor=float(os.environ.get('DPR','2')))
    pg = logado.new_page()
    pg.goto(f'{base}/login.php')
    pg.fill('input[name=email]', 'qa@rets.app'); pg.fill('input[name=senha]', 'demo1234')
    pg.click('button[type=submit]'); pg.wait_for_load_state()
    anonimo = nav.new_context(device_scale_factor=float(os.environ.get('DPR','2')))
    for item in itens:
        caminho, arq, w, h, full = item.split('|')
        ctx = anonimo if caminho.startswith('!') else logado
        pg = ctx.new_page(); pg.set_viewport_size({'width': int(w), 'height': int(h)})
        pg.goto(f"{base}/{caminho.lstrip('!')}"); pg.wait_for_load_state('networkidle')
        pg.screenshot(path=os.path.join(saida, arq), full_page=full == '1')
        print(arq, pg.url)
        pg.close()
    nav.close()
