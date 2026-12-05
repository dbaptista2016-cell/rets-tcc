"""Evidência protegida: abre o endereço de uma evidência numa sessão anônima (sem login)."""
import sys, os, json, urllib.request
SP = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(SP, 'pylib'))
from playwright.sync_api import sync_playwright
from PIL import Image, ImageDraw, ImageFont

BASE = 'https://rets-tcc.alwaysdata.net'
out = os.path.join(SP, 'bloqueio'); os.makedirs(out, exist_ok=True)
res = {}

# 1) Requisição HTTP direta, sem cookie de sessão.
class SemRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
op = urllib.request.build_opener(SemRedirect())
for url in (f'{BASE}/arquivo.php?id=5', f'{BASE}/arquivo.php?id=7', f'{BASE}/exportar_pdf.php?id=6'):
    try:
        r = op.open(url); res[url] = {'status': r.status, 'tipo': r.headers.get('Content-Type')}
    except urllib.error.HTTPError as e:
        res[url] = {'status': e.code, 'location': e.headers.get('Location')}
print(json.dumps(res, indent=1))

# 2) Navegador em janela anônima (contexto novo, sem cookies), com a barra de endereço desenhada no print.
with sync_playwright() as p:
    nav = p.chromium.launch(channel='chrome')
    ctx = nav.new_context(viewport={'width': 1100, 'height': 650}, device_scale_factor=1.5)
    pg = ctx.new_page()
    pedido = f'{BASE}/arquivo.php?id=5'
    pg.goto(pedido); pg.wait_for_load_state('networkidle')
    final = pg.url
    pg.screenshot(path=os.path.join(out, '_tela.png'))
    nav.close()
tela = Image.open(os.path.join(out, '_tela.png'))
w, h = tela.size
barra = 90
img = Image.new('RGB', (w, h + barra), 'white'); img.paste(tela, (0, barra))
d = ImageDraw.Draw(img)
fonte = ImageFont.truetype('C:/Windows/Fonts/segoeui.ttf', 22); negrito = ImageFont.truetype('C:/Windows/Fonts/segoeuib.ttf', 22)
d.rectangle((0, 0, w, barra), fill=(241, 245, 249)); d.line((0, barra - 1, w, barra - 1), fill=(203, 213, 225), width=2)
d.text((20, 12), 'Endereço aberto (sessão anônima, sem login):', font=negrito, fill=(15, 23, 42))
d.text((20, 48), f'{pedido}   →   redirecionado para {final}', font=fonte, fill=(185, 28, 28))
img.save(os.path.join(out, 'evidencia-bloqueada-sem-login.png')); os.remove(os.path.join(out, '_tela.png'))
res['navegador'] = {'pedido': pedido, 'final': final}
json.dump(res, open(os.path.join(out, 'resultado.json'), 'w'), indent=1)
print(final)
