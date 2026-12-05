"""RNF05 (limites e tipo real do arquivo), RNF08 (hash) e RNF09 (Chrome e Edge)."""
import sys, os, json, subprocess
SP = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, SP); sys.path.insert(0, os.path.join(SP, 'pylib'))
from rets_cli import Rets
from PIL import Image
from playwright.sync_api import sync_playwright

out = os.path.join(SP, 'testes_rnf'); os.makedirs(out, exist_ok=True)
res = {}

# RNF05 — na versão local (para não encher o 1 GB da hospedagem com arquivos de teste).
grande = os.path.join(out, 'imagem-11mb.png')
if not os.path.exists(grande):
    Image.frombytes('RGB', (2000, 1900), os.urandom(2000 * 1900 * 3)).save(grande)  # ruído não comprime: ~11 MB
falso = os.path.join(out, 'nao-e-imagem.png')
open(falso, 'w').write('isto é texto com extensão .png')
c = Rets('http://localhost:8000'); c.login()
rid = c.criar_relatorio(titulo='temp RNF05', descricao='', pre_condicoes='', severidade='Baixa', status='Pendente', projeto_id='1', ambiente_id='1')
for nome, arq in (('png_11mb', grande), ('texto_renomeado_png', falso)):
    try:
        c.upload(rid, arq, 't'); res[nome] = 'ACEITO'
    except RuntimeError as e:
        res[nome] = f'RECUSADO: {e}'
res['tamanho_png_11mb'] = os.path.getsize(grande)
c.post(f'relatorio.php?id={rid}', {'acao': 'excluir_relatorio'})

# RNF08 — o que o banco guarda na coluna senha_hash.
php = r'C:\xampp\php\php.exe'
res['hash'] = subprocess.run([php, '-r', 'require "app/helpers.php"; require "app/db.php"; $h = db()->query("SELECT senha_hash FROM usuarios LIMIT 1")->fetchColumn(); echo substr($h, 0, 7), "... (", strlen($h), " caracteres)";'],
                             cwd=r'C:\Users\Daniel Baptista\RETS-PHP', capture_output=True, text=True).stdout

# RNF09 — fluxo principal na versão publicada, no Chrome e no Edge instalados.
base = 'https://rets-tcc.alwaysdata.net'
with sync_playwright() as p:
    for canal in ('chrome', 'msedge'):
        nav = p.chromium.launch(channel=canal)
        pg = nav.new_page(viewport={'width': 1280, 'height': 800}, accept_downloads=True)
        pg.goto(f'{base}/login.php'); pg.fill('input[name=senha]', 'demo1234')
        with pg.expect_navigation(): pg.click('button[type=submit]')
        versao = nav.version
        pg.goto(f'{base}/relatorio.php?id=6')
        video_ok = pg.evaluate("() => { const v = document.querySelector('video'); return v ? v.canPlayType('video/mp4') : 'sem video' }")
        imgs = pg.evaluate("() => [...document.querySelectorAll('.evidencia img')].every(i => i.complete && i.naturalWidth > 0)")
        with pg.expect_download() as d: pg.click('a.btn-primario:has-text(\"Exportar PDF\")')
        caminho = os.path.join(out, f'pdf-{canal}.pdf'); d.value.save_as(caminho)
        pg.screenshot(path=os.path.join(out, f'detalhe-{canal}.png'))
        res[canal] = {'versao': versao, 'imagens_carregadas': imgs, 'video_mp4': video_ok, 'pdf_bytes': os.path.getsize(caminho)}
        nav.close()
print(json.dumps(res, ensure_ascii=False, indent=1))
json.dump(res, open(os.path.join(out, 'resultado.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
