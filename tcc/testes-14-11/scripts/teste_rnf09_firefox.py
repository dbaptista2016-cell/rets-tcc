"""RNF09 (funcionar no Chrome, Firefox e Edge): fluxo principal no Firefox
instalado, na versão publicada, em 14/11/2026. Chrome e Edge foram testados em
24/10 (testes_rnf.py). Usa o Selenium com o Firefox real (janela visível).

Fluxo: login -> cadastra o ambiente Firefox -> lista -> detalhe do relatório 6
(imagens e vídeo) -> exporta o PDF -> sai -> tenta abrir uma evidência sem login.
"""
import os, re, json, time, datetime, glob
from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.firefox.options import Options
from selenium.webdriver.support.ui import WebDriverWait

BASE = 'https://rets-tcc.alwaysdata.net'
AQUI = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(AQUI, '..', 'resultados', 'rnf09_firefox'); os.makedirs(OUT, exist_ok=True)
OUT = os.path.abspath(OUT)
for f in glob.glob(os.path.join(OUT, '*.pdf')): os.remove(f)

op = Options()
op.binary_location = r'C:\Program Files\Mozilla Firefox\firefox.exe'
op.set_preference('browser.download.folderList', 2)
op.set_preference('browser.download.dir', OUT)
op.set_preference('browser.download.useDownloadDir', True)
op.set_preference('browser.helperApps.neverAsk.saveToDisk', 'application/pdf')
op.set_preference('pdfjs.disabled', True)
op.set_preference('media.autoplay.default', 0)
nav = webdriver.Firefox(options=op)
nav.set_window_size(1280, 900)
espera = WebDriverWait(nav, 30)
res = {'data': datetime.datetime.now().strftime('%d/%m/%Y %H:%M'), 'base': BASE,
       'navegador': f"Firefox {nav.capabilities['browserVersion']}", 'passos': []}

def passo(nome, ok, detalhe=''):
    res['passos'].append({'passo': nome, 'resultado': 'OK' if ok else 'FALHOU', 'detalhe': detalhe})
    print(('OK   ' if ok else 'FALHOU ') + nome, detalhe, flush=True)

def foto(nome):
    nav.save_full_page_screenshot(os.path.join(OUT, nome))

try:
    # 1. Login (a tela não traz mais o usuário de demonstração preenchido)
    nav.get(f'{BASE}/login.php'); foto('01-login.png')
    vazio = nav.find_element(By.NAME, 'email').get_attribute('value') == ''
    nav.find_element(By.NAME, 'email').send_keys('qa@rets.app')
    nav.find_element(By.NAME, 'senha').send_keys('demo1234')
    nav.find_element(By.CSS_SELECTOR, 'button[type=submit]').click()
    espera.until(lambda d: 'login.php' not in d.current_url)
    passo('Login', 'index.php' in nav.current_url or nav.current_url.rstrip('/') == BASE,
          f'campos vazios ao abrir: {vazio}; depois do login: {nav.current_url}')

    # 2. Ambiente do teste cadastrado pelo próprio Firefox
    nav.get(f'{BASE}/ambientes.php')
    versao = nav.capabilities['browserVersion'].split('.')[0]
    nome_nav = f'Firefox {versao}'
    if nome_nav not in nav.page_source:
        nav.find_element(By.NAME, 'sistema_operacional').send_keys('Windows 11')
        nav.find_element(By.NAME, 'navegador').send_keys(nome_nav)
        nav.find_element(By.CSS_SELECTOR, '.form-ambientes button[type=submit]').click()
        time.sleep(1.5)
    passo('Cadastrar ambiente Windows 11 · ' + nome_nav, nome_nav in nav.page_source)
    foto('02-ambientes.png')

    # 3. Lista de relatórios
    t = time.perf_counter(); nav.get(f'{BASE}/index.php'); seg = time.perf_counter() - t
    total = re.search(r'(\d+) de (\d+) relat', nav.page_source)
    passo('Lista de relatórios', bool(total), f'{total.group(0) if total else "?"}; carregou em {seg:.2f} s')
    foto('03-lista.png')

    # 4. Detalhe do relatório 6 (passos, imagens e vídeo)
    nav.get(f'{BASE}/relatorio.php?id=6'); time.sleep(2)
    imgs = nav.execute_script("return [...document.querySelectorAll('.evidencia img')].map(i => i.complete && i.naturalWidth > 0)")
    passo('Imagens das evidências carregadas', bool(imgs) and all(imgs), f'{sum(imgs)} de {len(imgs)}')
    pode = nav.execute_script("const v = document.querySelector('video'); return v ? v.canPlayType('video/mp4') : 'sem video'")
    tocou = nav.execute_async_script("""
        const fim = arguments[arguments.length - 1], v = document.querySelector('video');
        if (!v) return fim('sem video');
        v.muted = true;
        v.play().then(() => setTimeout(() => fim({tempo: v.currentTime, largura: v.videoWidth, altura: v.videoHeight}), 1500))
                .catch(e => fim('erro: ' + e.message));""")
    ok_video = isinstance(tocou, dict) and tocou['tempo'] > 0
    passo('Vídeo MP4 reproduz no navegador', ok_video, f'canPlayType={pode}; {tocou}')
    nav.execute_script("document.querySelector('video') && document.querySelector('video').pause()")
    nav.execute_script("window.scrollTo(0, 0)"); foto('04-detalhe-relatorio-6.png')

    # 5. Exportar PDF
    nav.find_element(By.LINK_TEXT, 'Exportar PDF').click()
    pdfs = []
    for _ in range(60):
        pdfs = [f for f in glob.glob(os.path.join(OUT, '*.pdf')) if os.path.getsize(f) > 0]
        if pdfs and not glob.glob(os.path.join(OUT, '*.part')): break
        time.sleep(0.5)
    cab = open(pdfs[0], 'rb').read(5) if pdfs else b''
    passo('Exportar PDF', cab == b'%PDF-', f'{os.path.basename(pdfs[0])} ({os.path.getsize(pdfs[0])} bytes)' if pdfs else 'nenhum arquivo')

    # 6. Sair e 7. evidência sem login volta para o login
    evid = re.search(r'arquivo\.php\?id=(\d+)', nav.page_source).group(1)
    nav.find_element(By.CSS_SELECTOR, '.btn-sair').click()
    espera.until(lambda d: 'login.php' in d.current_url)
    passo('Sair', 'login.php' in nav.current_url, nav.current_url)
    nav.get(f'{BASE}/arquivo.php?id={evid}')
    passo('Evidência sem login vai para o login', 'login.php' in nav.current_url, nav.current_url)
    foto('05-evidencia-sem-login.png')
finally:
    nav.quit()

res['aprovado'] = all(p['resultado'] == 'OK' for p in res['passos'])
json.dump(res, open(os.path.join(OUT, 'resultado.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print('APROVADO' if res['aprovado'] else 'COM FALHA')
