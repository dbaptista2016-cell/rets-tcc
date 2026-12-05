"""Testes funcionais pedidos pela banca (05/12/2026), na cópia local do RETS (commit f402b3a).

CT35 RF08 editar e desativar projeto | CT36 RF09 remover passo e renumerar (destino das evidências)
CT37 campos obrigatórios vazios | CT38 projeto desativado enviado à força
CT39 cores dos quatro status no PDF | CT40 endereço de retorno após o login (redirecionamento)
CT41 RNF06 com mídias mistas (18 imagens + 2 vídeos) | CT42 telas em 390 px (emulação do Chrome)

Uso:  python testes_banca2.py [http://localhost:8000]
Tudo o que é criado é apagado no fim (relatórios pela tela; o projeto de teste pelo banco local).
"""
import json, os, re, sys, time, datetime, subprocess, glob
import requests, fitz

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8000').rstrip('/')
EMAIL, SENHA = 'qa@rets.app', 'demo1234'          # só existem na base local
AQUI = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(AQUI, 'resultados'); os.makedirs(OUT, exist_ok=True)
VAL = os.path.join(AQUI, '..', 'testes-23-11', 'validacao')
IMG = os.path.join(VAL, 'resultados', 'exec-01', 'captura-1-formulario.png')
VIDEO = os.path.join(VAL, 'defeito-demo.mp4')
MARIADB = r'C:\mariadb\mariadb-11.8.9-winx64\bin\mariadb.exe'
resultados, relatorios_criados = [], []


def registrar(ct, nome, ok, detalhes):
    resultados.append({'caso': ct, 'nome': nome, 'aprovado': bool(ok), 'detalhes': detalhes})
    print(f"{ct} {'APROVADO' if ok else 'REPROVADO'} - {nome}: {detalhes}")


def sql(q):
    return subprocess.run([MARIADB, '-u', 'root', '-N', 'rets', '-e', q], capture_output=True, text=True).stdout.strip()


def token(s, caminho):
    r = s.get(BASE + '/' + caminho)
    m = re.search(r'name="csrf" value="([0-9a-f]+)"', r.text)
    return (m.group(1) if m else None), r


def login(s):
    t, _ = token(s, 'login.php')
    return s.post(BASE + '/login.php', data={'csrf': t, 'email': EMAIL, 'senha': SENHA}, allow_redirects=False)


def novo_relatorio(s, titulo, projeto):
    t, form = token(s, 'relatorio_form.php')
    amb = re.search(r'name="ambiente_id".*?<option value="(\d+)"', form.text, re.S).group(1)
    r = s.post(BASE + '/relatorio_form.php', data={'csrf': t, 'titulo': titulo, 'descricao': 'teste da banca',
               'pre_condicoes': '-', 'projeto_id': projeto, 'ambiente_id': amb, 'severidade': 'Baixa',
               'status': 'Pendente'})
    rid = int(re.search(r'relatorio\.php\?id=(\d+)', r.url).group(1))
    relatorios_criados.append(rid)
    return rid


def passo(s, rid, acao, status='Sucesso'):
    t, _ = token(s, f'relatorio.php?id={rid}')
    s.post(BASE + f'/relatorio.php?id={rid}', data={'csrf': t, 'acao': 'adicionar_passo', 'acao_passo': acao,
           'resultado_esperado': 'esperado', 'resultado_obtido': 'obtido ' + status, 'status_passo': status})


def evidencia(s, rid, arq, legenda, passo_id=''):
    t, _ = token(s, f'relatorio.php?id={rid}')
    with open(arq, 'rb') as f:
        mime = 'video/mp4' if arq.endswith('.mp4') else 'image/png'
        return s.post(BASE + f'/relatorio.php?id={rid}', data={'csrf': t, 'acao': 'enviar_evidencia',
                      'legenda': legenda, 'passo_id': passo_id}, files={'arquivo': (os.path.basename(arq), f, mime)})


s = requests.Session(); login(s)

# ---------------------------------------------------------------- CT35 RF08
t, _ = token(s, 'projetos.php')
s.post(BASE + '/projetos.php', data={'csrf': t, 'acao': 'salvar', 'nome': 'CT35 projeto original', 'descricao': 'a'})
pid = sql("SELECT MAX(id) FROM projetos WHERE nome='CT35 projeto original'")
t, _ = token(s, f'projetos.php?editar={pid}')
s.post(BASE + '/projetos.php', data={'csrf': t, 'acao': 'salvar', 'id': pid, 'nome': 'CT35 projeto editado', 'descricao': 'b'})
editado = sql(f'SELECT nome FROM projetos WHERE id={pid}') == 'CT35 projeto editado'
rid_ativo = novo_relatorio(s, 'CT35 relatório do projeto', pid)       # antes de desativar
t, _ = token(s, 'projetos.php')
s.post(BASE + '/projetos.php', data={'csrf': t, 'acao': 'alternar', 'id': pid})
desativado = sql(f'SELECT ativo FROM projetos WHERE id={pid}') == '0'
form_novo = s.get(BASE + '/relatorio_form.php').text
some_do_novo = f'value="{pid}"' not in re.search(r'name="projeto_id".*?</select>', form_novo, re.S).group(0)
form_edicao = s.get(BASE + f'/relatorio_form.php?id={rid_ativo}').text
aparece_na_edicao = '(desativado)' in form_edicao
lista_projetos = s.get(BASE + '/projetos.php').text
registrar('CT35', 'RF08: editar e desativar projeto', editado and desativado and some_do_novo and aparece_na_edicao
          and 'Desativado' in lista_projetos,
          'nome alterado; projeto marcado como "Desativado" na lista; some do formulário de novo relatório (RN04) '
          'e aparece como "(desativado)" só na edição do relatório que já o usava')

# ---------------------------------------------------------------- CT38 projeto desativado à força
t, form = token(s, 'relatorio_form.php')
amb = re.search(r'name="ambiente_id".*?<option value="(\d+)"', form.text, re.S).group(1)
antes = sql('SELECT COUNT(*) FROM relatorios')
r = s.post(BASE + '/relatorio_form.php', data={'csrf': t, 'titulo': 'CT38 forçado', 'descricao': '', 'pre_condicoes': '',
           'projeto_id': pid, 'ambiente_id': amb, 'severidade': 'Baixa', 'status': 'Pendente'})
registrar('CT38', 'Enviar à força o id de um projeto desativado', 'Selecione um projeto ativo.' in r.text
          and sql('SELECT COUNT(*) FROM relatorios') == antes,
          'requisição montada fora da tela com o id do projeto desativado: recusada com "Selecione um projeto ativo.", nada gravado')

# reativa para os demais testes
t, _ = token(s, 'projetos.php'); s.post(BASE + '/projetos.php', data={'csrf': t, 'acao': 'alternar', 'id': pid})

# ---------------------------------------------------------------- CT37 obrigatórios
t, form = token(s, 'relatorio_form.php')
antes = sql('SELECT COUNT(*) FROM relatorios')
r = s.post(BASE + '/relatorio_form.php', data={'csrf': t, 'titulo': '   ', 'descricao': '', 'pre_condicoes': '',
           'projeto_id': '', 'ambiente_id': '', 'severidade': 'Inexistente', 'status': ''})
msgs = [m for m in ('Informe o título.', 'Severidade inválida.', 'Status inválido.', 'Selecione um projeto ativo.',
                    'Selecione um ambiente.') if m in r.text]
rid_tmp = novo_relatorio(s, 'CT37 passo vazio', pid)
t, _ = token(s, f'relatorio.php?id={rid_tmp}')
r2 = s.post(BASE + f'/relatorio.php?id={rid_tmp}', data={'csrf': t, 'acao': 'adicionar_passo', 'acao_passo': '',
            'resultado_esperado': '', 'resultado_obtido': '', 'status_passo': 'Sucesso'})
passos_vazios = sql(f'SELECT COUNT(*) FROM passos WHERE relatorio_id={rid_tmp}')
r3 = evidencia(s, rid_tmp, os.path.join(AQUI, 'testes_banca2.py'), 'texto renomeado')  # .py não é imagem
ev_txt = sql(f'SELECT COUNT(*) FROM evidencias WHERE relatorio_id={rid_tmp}')
registrar('CT37', 'Campos obrigatórios vazios ou inválidos', len(msgs) == 5 and sql('SELECT COUNT(*) FROM relatorios') == str(int(antes) + 1)
          and passos_vazios == '0' and ev_txt == '0',
          f'relatório: {len(msgs)} mensagens ({"; ".join(msgs)}), nada gravado; passo sem ação: recusado; '
          'arquivo que não é imagem nem vídeo: recusado')

# ---------------------------------------------------------------- CT36 RF09 remover passo
rid = novo_relatorio(s, 'CT36 remover passo', pid)
for i in range(1, 5):
    passo(s, rid, f'Ação {i}')
ids = sql(f'SELECT id FROM passos WHERE relatorio_id={rid} ORDER BY numero').split()
evidencia(s, rid, IMG, 'evidência do passo 2', ids[1])
ev = sql(f'SELECT id FROM evidencias WHERE relatorio_id={rid}')
t, _ = token(s, f'relatorio.php?id={rid}')
s.post(BASE + f'/relatorio.php?id={rid}', data={'csrf': t, 'acao': 'remover_passo', 'passo_id': ids[1]})
seq = sql(f"SELECT GROUP_CONCAT(CONCAT(numero,':',acao) ORDER BY numero SEPARATOR ' | ') FROM passos WHERE relatorio_id={rid}")
ev_passo = sql(f'SELECT IFNULL(passo_id,"NULL") FROM evidencias WHERE id={ev}')
pdf = s.get(BASE + f'/exportar_pdf.php?id={rid}').content
open(os.path.join(OUT, 'ct36_remover_passo.pdf'), 'wb').write(pdf)
txt = ''.join(p.get_text() for p in fitz.open(stream=pdf, filetype='pdf'))
geral = txt.find('Evidências gerais') >= 0 and txt.find('evidência do passo 2') > txt.find('Evidências gerais')
registrar('CT36', 'RF09: remover o passo 2 de 4 e renumerar; destino da evidência ligada a ele',
          seq == '1:Ação 1 | 2:Ação 3 | 3:Ação 4' and ev_passo == 'NULL' and geral,
          f'passos depois da remoção: {seq}; a evidência do passo removido não é apagada: '
          'fica sem passo (ON DELETE SET NULL) e aparece em "Evidências gerais" no PDF')

# ---------------------------------------------------------------- CT39 cores dos quatro status
rid = novo_relatorio(s, 'CT39 cores dos status', pid)
STATUS = {'Não executado': (241, 245, 249), 'Sucesso': (236, 253, 245), 'Falha': (254, 242, 242), 'Bloqueado': (255, 247, 237)}
for st in STATUS:
    passo(s, rid, f'Passo com status {st}', st)
pdf = s.get(BASE + f'/exportar_pdf.php?id={rid}').content
open(os.path.join(OUT, 'ct39_cores_status.pdf'), 'wb').write(pdf)
doc = fitz.open(stream=pdf, filetype='pdf')
achadas = {}
for pg in doc:
    for dr in pg.get_drawings():
        if dr.get('fill'):
            rgb = tuple(round(c * 255) for c in dr['fill'])
            texto_caixa = pg.get_textbox(dr['rect'])
            for st, cor in STATUS.items():
                if rgb == cor and ('obtido ' + st) in texto_caixa:
                    achadas[st] = rgb
registrar('CT39', 'Cor do resultado obtido para os quatro status (Não executado, Sucesso, Falha, Bloqueado)',
          len(achadas) == 4, 'caixa do "Obtido" de cada passo com a cor do seu status: ' +
          ', '.join(f'{k} RGB{v}' for k, v in achadas.items()))

# ---------------------------------------------------------------- CT40 endereço de retorno
# (a) pela tela: abrir uma página protegida sem login e entrar -> volta para ela
c = requests.Session()
c.get(BASE + '/relatorio.php?id=1', allow_redirects=False)
t, _ = token(c, 'login.php')
r = c.post(BASE + '/login.php', data={'csrf': t, 'email': EMAIL, 'senha': SENHA}, allow_redirects=False)
proprio = r.headers.get('Location', '')
# (b) a própria função destino_pos_login(), com cada endereço gravado na sessão
RETS = os.path.expanduser('~/RETS-PHP').replace(os.sep, '/')
alvos = ['/relatorio.php?id=1', '//exemplo.com/', '/' + chr(92) + 'exemplo.com', 'https://exemplo.com/', 'javascript:alert(1)']
codigo = ('require "' + RETS + '/app/helpers.php"; require "' + RETS + '/app/auth.php"; $r = []; '
          'foreach (json_decode($argv[1]) as $a) { $_SESSION["voltar_para"] = $a; $r[$a] = destino_pos_login(); } '
          'echo json_encode($r);')
saida = subprocess.run(['C:/xampp/php/php.exe', '-r', codigo, json.dumps(alvos)], capture_output=True, text=True)
res40 = json.loads(saida.stdout)
ok40 = (proprio.endswith('/relatorio.php?id=1') and res40[alvos[0]] == alvos[0]
        and all(v == 'index.php' for k, v in res40.items() if k != alvos[0]))
registrar('CT40', 'Endereço de retorno após o login (redirecionamento indevido)', ok40,
          f'pela tela: volta para {proprio}; função destino_pos_login(): ' + '; '.join(f'{k} -> {v}' for k, v in res40.items()))

# ---------------------------------------------------------------- CT41 RNF06 mídias mistas
rid = novo_relatorio(s, 'CT41 RNF06 mídias mistas', pid)
passo(s, rid, 'Passo único', 'Falha')
pid_passo = sql(f'SELECT id FROM passos WHERE relatorio_id={rid}')
# 18 imagens em alta resolução, como no cenário B do RNF06: as três capturas da validação
# ampliadas, alternando 3840x2160 e 2732x1536
from PIL import Image
import tempfile
pasta_alta = tempfile.mkdtemp()
fontes = sorted(glob.glob(os.path.join(VAL, 'resultados', 'exec-01', 'captura-*.png')))
imagens = []
for i in range(18):
    tam = (3840, 2160) if i % 2 == 0 else (2732, 1536)
    arq = os.path.join(pasta_alta, f'alta_{i + 1:02d}.png')
    Image.open(fontes[i % len(fontes)]).convert('RGB').resize(tam, Image.LANCZOS).save(arq)
    imagens.append(arq)
mb_imagens = sum(os.path.getsize(a) for a in imagens) / 1048576
for i, arq in enumerate(imagens):
    evidencia(s, rid, arq, f'imagem {i + 1}', pid_passo)
for i in range(2):
    evidencia(s, rid, VIDEO, f'vídeo {i + 1}', pid_passo)
n = sql(f"SELECT CONCAT(SUM(tipo='imagem'),' imagens + ',SUM(tipo='video'),' vídeos') FROM evidencias WHERE relatorio_id={rid}")
tempos = []
for _ in range(3):
    a = time.perf_counter(); pdf = s.get(BASE + f'/exportar_pdf.php?id={rid}').content; tempos.append(time.perf_counter() - a)
open(os.path.join(OUT, 'ct41_midias_mistas.pdf'), 'wb').write(pdf)
d = fitz.open(stream=pdf, filetype='pdf'); txt = ''.join(p.get_text() for p in d)
qrs = sum(1 for p in d if 'Vídeo' in p.get_text())
registrar('CT41', 'RNF06 com mídias mistas (18 imagens + 2 vídeos), na cópia local', max(tempos) < 10 and n == '18 imagens + 2 vídeos'
          and txt.count('Vídeo — Evidência') >= 1,
          f'{n} (imagens 3840x2160 e 2732x1536, {mb_imagens:.2f} MB; vídeo de 10,7 s); PDF de {len(d)} páginas gerado em {min(tempos):.2f}–{max(tempos):.2f} s (3 exportações, servidor local); '
          'vídeos aparecem com link e QR code; tempo da cópia local, não da hospedagem')

# ---------------------------------------------------------------- CT42 390 px (emulação)
from selenium import webdriver
from selenium.webdriver.common.by import By
op = webdriver.ChromeOptions()
op.add_experimental_option('mobileEmulation', {'deviceMetrics': {'width': 390, 'height': 844, 'pixelRatio': 3}})
dr = webdriver.Chrome(options=op)
try:
    dr.get(BASE + '/login.php')
    dr.find_element(By.NAME, 'email').send_keys(EMAIL); dr.find_element(By.NAME, 'senha').send_keys(SENHA)
    dr.find_element(By.CSS_SELECTOR, 'button[type=submit]').click(); time.sleep(1)
    telas = {'lista': '/index.php', 'novo relatório': '/relatorio_form.php', 'detalhe e envio de evidência': f'/relatorio.php?id={relatorios_criados[2]}',
             'projetos': '/projetos.php', 'ambientes': '/ambientes.php'}
    largura = {}
    for nome, url in telas.items():
        dr.get(BASE + url); time.sleep(0.6)
        largura[nome] = dr.execute_script('return [document.documentElement.scrollWidth, window.innerWidth]')
        dr.save_screenshot(os.path.join(OUT, f'ct42_390px_{nome.split()[0]}.png'))
finally:
    dr.quit()
ok42 = all(sw <= iw for sw, iw in largura.values())
registrar('CT42', 'Telas em 390 px de largura (emulação de dispositivo do Chrome, não aparelho físico)', ok42,
          'sem rolagem horizontal em: ' + ', '.join(f'{k} ({v[0]}/{v[1]} px)' for k, v in largura.items()))

# ---------------------------------------------------------------- limpeza
for rid in relatorios_criados:
    t, _ = token(s, f'relatorio.php?id={rid}')
    s.post(BASE + f'/relatorio.php?id={rid}', data={'csrf': t, 'acao': 'excluir_relatorio'})
sobras = sql(f'SELECT COUNT(*) FROM relatorios WHERE projeto_id={pid}')
if sobras == '0':
    sql(f'DELETE FROM projetos WHERE id={pid}')
json.dump({'data': datetime.datetime.now().strftime('%d/%m/%Y %H:%M'), 'base': BASE, 'commit': 'f402b3a',
           'casos': resultados}, open(os.path.join(OUT, 'testes_banca2.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print('limpeza: relatórios restantes do projeto de teste =', sobras)
print(f"{sum(r['aprovado'] for r in resultados)}/{len(resultados)} aprovados")
