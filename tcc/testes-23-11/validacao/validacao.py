"""Validação automatizada do RETS (seção 3.4 da monografia).

Em cada uma das N execuções, o Selenium, com a janela do Chrome visível, na versão publicada:
  1. reproduz o defeito no sistema de demonstração (/demo/) e captura três telas;
  2. entra no RETS com a conta criada para o teste;
  3. cadastra o relatório (título, descrição, pré-condições, severidade, status, projeto, ambiente);
  4. registra os quatro passos, com resultado esperado, obtido e status;
  5. envia as três capturas e o vídeo do defeito, cada um ligado ao seu passo, com legenda;
  6. exporta o PDF;
e mede o tempo de cada etapa. Depois, lê o PDF e confere os seis itens de completude e a estrutura,
e apaga o relatório de teste. Senha da conta em RETS_SENHA (não fica gravada).
Uso: python validacao.py [N=10]
"""
import os, re, sys, json, time, glob, shutil, datetime
import fitz
from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import Select, WebDriverWait
from selenium.webdriver.support import expected_conditions as EC

sys.stdout.reconfigure(encoding='utf-8')
BASE = 'https://rets-tcc.alwaysdata.net'
DEMO = BASE + '/demo/'
EMAIL = 'validacao@rets.app'
SENHA = os.environ['RETS_SENHA']
N = int(sys.argv[1]) if len(sys.argv) > 1 else 10
AQUI = os.path.dirname(os.path.abspath(__file__))
RES = os.path.join(AQUI, 'resultados'); os.makedirs(RES, exist_ok=True)
DOWN = os.path.join(AQUI, 'downloads'); shutil.rmtree(DOWN, ignore_errors=True); os.makedirs(DOWN)
VIDEO = os.path.join(AQUI, 'defeito-demo.mp4')
PROJETO = 'Cadastro de Clientes (demonstração)'

op = webdriver.ChromeOptions()
op.add_experimental_option('prefs', {'download.default_directory': DOWN, 'download.prompt_for_download': False,
                                     'plugins.always_open_pdf_externally': True})
d = webdriver.Chrome(options=op)
d.set_window_size(1366, 900)
esp = WebDriverWait(d, 90)
VERSAO_CHROME = d.capabilities['browserVersion'].split('.')[0]
AMBIENTE = f'Windows 11 · Chrome {VERSAO_CHROME}'


def pronto():
    esp.until(lambda x: x.execute_script('return document.readyState') == 'complete')


def enviar(botao):
    botao.click(); esp.until(EC.staleness_of(botao)); pronto()


def campo(nome, valor, form=None):
    el = (form or d).find_element(By.NAME, nome); el.clear(); el.send_keys(valor)


def entrar():
    d.get(BASE + '/login.php'); pronto()
    campo('email', EMAIL); campo('senha', SENHA)
    enviar(d.find_element(By.CSS_SELECTOR, 'button[type=submit]'))
    if 'login.php' in d.current_url:
        raise SystemExit('login falhou')


def preparar():
    """Fora da medição: garante o projeto do sistema de demonstração e o ambiente do Chrome em uso."""
    entrar()
    d.get(BASE + '/projetos.php'); pronto()
    if PROJETO not in d.page_source:
        f = d.find_element(By.NAME, 'nome').find_element(By.XPATH, './ancestor::form')
        campo('nome', PROJETO, f); campo('descricao', 'Sistema fictício usado na validação automatizada do RETS, sem dados reais.', f)
        enviar(f.find_element(By.CSS_SELECTOR, 'button[type=submit]'))
    d.get(BASE + '/ambientes.php'); pronto()
    if AMBIENTE not in d.page_source.replace('&nbsp;', ' '):
        f = d.find_element(By.NAME, 'sistema_operacional').find_element(By.XPATH, './ancestor::form')
        campo('sistema_operacional', 'Windows 11', f); campo('navegador', f'Chrome {VERSAO_CHROME}', f)
        enviar(f.find_element(By.CSS_SELECTOR, 'button[type=submit]'))
    d.delete_all_cookies()


PASSOS = [
    ('Abrir o sistema de demonstração em https://rets-tcc.alwaysdata.net/demo/',
     'Tela de cadastro com o formulário e a lista de clientes vazia', 'Tela exibida normalmente', 'Sucesso'),
    ('Preencher nome "José da Silva", e-mail "jose.silva@exemplo.com" e cidade "São Paulo"',
     'Os campos aceitam nome e cidade com acento', 'Campos preenchidos com os acentos corretos', 'Sucesso'),
    ('Clicar em "Salvar cliente"', 'Mensagem de sucesso com o nome correto',
     'Mensagem "Cliente "José da Silva" cadastrado com sucesso."', 'Sucesso'),
    ('Conferir o cliente na lista "Clientes cadastrados"', 'Nome "José da Silva" e cidade "São Paulo" na lista',
     'A lista mostra "JosÃ© da Silva" e "SÃ£o Paulo": os caracteres acentuados aparecem trocados', 'Falha'),
]
TITULO = 'Nome e cidade com acento aparecem com caracteres trocados na lista de clientes'


def reproduzir(pasta):
    d.get(DEMO); pronto()
    for i, v in (('nome', 'José da Silva'), ('email', 'jose.silva@exemplo.com'), ('cidade', 'São Paulo')):
        d.find_element(By.ID, i).send_keys(v)
    a = os.path.join(pasta, 'captura-1-formulario.png'); d.save_screenshot(a)
    d.find_element(By.CSS_SELECTOR, 'button[type=submit]').click()
    esp.until(EC.visibility_of_element_located((By.ID, 'msg')))
    b = os.path.join(pasta, 'captura-2-mensagem.png'); d.save_screenshot(b)
    linha = d.find_element(By.CSS_SELECTOR, '#lista tr')
    d.execute_script('arguments[0].scrollIntoView({block:"center"})', linha)
    c = os.path.join(pasta, 'captura-3-lista.png'); d.save_screenshot(c)
    obtido = linha.text
    return [(a, 'Formulário preenchido com nome e cidade acentuados', 2),
            (b, 'Mensagem de sucesso com o nome correto', 3),
            (c, 'Lista de clientes com o nome e a cidade com caracteres trocados', 4),
            (VIDEO, 'Gravação da tela: cadastro do cliente e o nome trocado na lista', 4)], obtido


def cadastrar():
    d.get(BASE + '/relatorio_form.php'); pronto()
    campo('titulo', TITULO)
    campo('descricao', 'No sistema de demonstração, ao cadastrar um cliente com acento no nome ou na cidade, '
                       'a mensagem de sucesso mostra o texto certo, mas a lista de clientes mostra os caracteres '
                       'acentuados trocados ("JosÃ©", "SÃ£o Paulo"), como acontece quando um texto UTF-8 é lido como Latin-1.')
    campo('pre_condicoes', f'Sistema de demonstração aberto no Chrome {VERSAO_CHROME}, na versão 1.0; nenhum cliente cadastrado.')
    Select(d.find_element(By.NAME, 'severidade')).select_by_visible_text('Média')
    Select(d.find_element(By.NAME, 'status')).select_by_visible_text('Pendente')
    Select(d.find_element(By.NAME, 'projeto_id')).select_by_visible_text(PROJETO)
    sel = Select(d.find_element(By.NAME, 'ambiente_id'))
    sel.select_by_visible_text(next(o.text for o in sel.options if f'Chrome {VERSAO_CHROME}' in o.text))
    enviar(d.find_element(By.NAME, 'titulo').find_element(By.XPATH, './ancestor::form').find_element(By.CSS_SELECTOR, 'button[type=submit]'))
    m = re.search(r'relatorio\.php\?id=(\d+)', d.current_url)
    if not m:
        raise RuntimeError('relatório não foi criado: ' + d.current_url)
    return int(m.group(1))


def registrar_passos():
    for acao, esperado, obtido, status in PASSOS:
        f = d.find_element(By.CSS_SELECTOR, 'form.form-passo')
        campo('acao_passo', acao, f); campo('resultado_esperado', esperado, f); campo('resultado_obtido', obtido, f)
        Select(f.find_element(By.NAME, 'status_passo')).select_by_visible_text(status)
        enviar(f.find_element(By.CSS_SELECTOR, 'button[type=submit]'))


def enviar_evidencias(evid):
    for arq, legenda, passo in evid:
        f = d.find_element(By.CSS_SELECTOR, 'form.form-evidencia')
        campo('legenda', legenda, f)
        Select(f.find_element(By.NAME, 'passo_id')).select_by_visible_text(f'Passo {passo}')
        f.find_element(By.NAME, 'arquivo').send_keys(arq)
        enviar(f.find_element(By.CSS_SELECTOR, 'button[type=submit]'))
        if 'Evidência anexada' not in d.page_source:
            raise RuntimeError('envio recusado: ' + os.path.basename(arq))


def exportar(destino):
    antes = set(os.listdir(DOWN))
    d.find_element(By.LINK_TEXT, 'Exportar PDF').click()
    while True:
        novos = [f for f in set(os.listdir(DOWN)) - antes if f.endswith('.pdf')]
        if novos and not glob.glob(os.path.join(DOWN, '*.crdownload')):
            break
        time.sleep(0.05)
    shutil.move(os.path.join(DOWN, novos[0]), destino)


def excluir():
    f = d.find_element(By.CSS_SELECTOR, 'input[name=acao][value=excluir_relatorio]').find_element(By.XPATH, './ancestor::form')
    b = f.find_element(By.CSS_SELECTOR, 'button[type=submit]'); b.click()
    esp.until(EC.alert_is_present()).accept(); esp.until(EC.staleness_of(b)); pronto()
    return 'relatorio.php' not in d.current_url


ROTULOS = ['RELATÓRIO DE EVIDÊNCIAS DE TESTE', 'Projeto', 'Severidade', 'Ambiente', 'Status', 'Autor', 'Criado em',
           'Descrição do erro', 'Pré-condições', 'Passos de reprodução', 'Passo 1', 'Passo 2', 'Passo 3', 'Passo 4',
           'Vídeo — Evidência', 'Evidências gerais']


def analisar(pdf):
    doc = fitz.open(pdf)
    texto = '\n'.join(p.get_text() for p in doc)
    imagens = {x[0] for p in doc for x in p.get_images(full=True)}
    links = [l.get('uri') for p in doc for l in p.get_links() if l.get('uri')]
    # QR code: desenhado com retângulos na página do vídeo (centenas de módulos)
    pag_video = next((p for p in doc if 'Vídeo — Evidência' in p.get_text()), None)
    qr = pag_video is not None and len(pag_video.get_drawings()) > 200
    linhas = [l.strip() for l in texto.splitlines()]
    itens = {
        'titulo': TITULO in ' '.join(linhas),
        'ambiente': AMBIENTE in texto,
        'pre_condicoes': 'Pré-condições' in texto and 'nenhum cliente cadastrado' in texto,
        'passos_esperado_obtido': all(f'Passo {i}' in texto for i in range(1, 5))
                                  and texto.count('Esperado') >= 4 and texto.count('Obtido') >= 4,
        'duas_imagens': len(imagens) >= 2,
        'video_link_qr': any('arquivo.php?id=' in u for u in links) and qr,
    }
    # estrutura: os rótulos na ordem em que aparecem no texto
    pos, estrutura = 0, []
    for r in ROTULOS:
        i = texto.find(r, pos)
        if i >= 0:
            estrutura.append(r); pos = i + len(r)
    return {'itens': itens, 'completos': sum(itens.values()), 'paginas': len(doc), 'imagens': len(imagens),
            'bytes': os.path.getsize(pdf), 'estrutura': estrutura}


resultado = {'inicio': datetime.datetime.now().strftime('%d/%m/%Y %H:%M'), 'ambiente': AMBIENTE, 'execucoes': []}
try:
    preparar()
    for n in range(1, N + 1):
        pasta = os.path.join(RES, f'exec-{n:02d}'); shutil.rmtree(pasta, ignore_errors=True); os.makedirs(pasta)
        t = {}; rid = None
        try:
            c = time.perf_counter(); evid, linha = reproduzir(pasta); t['reproducao'] = time.perf_counter() - c
            c = time.perf_counter(); entrar(); t['login'] = time.perf_counter() - c
            c = time.perf_counter(); rid = cadastrar(); t['cadastro'] = time.perf_counter() - c
            c = time.perf_counter(); registrar_passos(); t['passos'] = time.perf_counter() - c
            c = time.perf_counter(); enviar_evidencias(evid); t['evidencias'] = time.perf_counter() - c
            pdf = os.path.join(pasta, 'relatorio.pdf')
            c = time.perf_counter(); exportar(pdf); t['pdf'] = time.perf_counter() - c
            t = {k: round(v, 2) for k, v in t.items()}
            t['total_rets'] = round(sum(v for k, v in t.items() if k != 'reproducao'), 2)
            a = analisar(pdf)
            ex = {'execucao': n, 'relatorio_id': rid, 'linha_na_lista': linha, 'tempos_s': t, **a}
        finally:
            if rid:
                d.get(f'{BASE}/relatorio.php?id={rid}'); pronto()
                apagado = excluir()
        ex['excluido'] = apagado
        resultado['execucoes'].append(ex)
        print(f"exec {n:2d}: {t} completude {a['completos']}/6, {a['paginas']} p., excluído {apagado}", flush=True)
        d.delete_all_cookies()
finally:
    resultado['fim'] = datetime.datetime.now().strftime('%d/%m/%Y %H:%M')
    json.dump(resultado, open(os.path.join(RES, 'validacao.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    d.quit()
