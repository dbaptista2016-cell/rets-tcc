"""RNF06, cenário A repetido em 23/11/2026 para explicar a 1ª rodada de 13,15 s de 24/10.
Gera 20 capturas reais do RETS (10 em 1920x1080 e 10 em 1366x768), monta um relatório
temporário com 4 passos e 5 evidências cada, exporta o PDF 10 vezes e apaga o relatório.
Também reexporta o PDF do relatório 6 (Apêndice B). Senha em RETS_SENHA."""
import os, re, json, time, datetime, glob
from playwright.sync_api import sync_playwright
from rets_cli import Rets

BASE = 'https://rets-tcc.alwaysdata.net'
AQUI = os.path.dirname(os.path.abspath(__file__))
RES = os.path.join(AQUI, '..', 'resultados'); os.makedirs(RES, exist_ok=True)
MID = os.path.join(AQUI, '..', 'midias_rnf06'); os.makedirs(MID, exist_ok=True)
SENHA = os.environ['RETS_SENHA']
TELAS = ['index.php', 'projetos.php', 'ambientes.php', 'relatorio.php?id=1', 'relatorio.php?id=2',
         'relatorio.php?id=3', 'relatorio.php?id=6', 'relatorio.php?id=9', 'relatorio.php?id=10', 'relatorio_form.php']

if len(glob.glob(os.path.join(MID, '*.png'))) < 20:
    with sync_playwright() as p:
        nav = p.chromium.launch(channel='chrome'); pg = nav.new_page()
        pg.goto(f'{BASE}/login.php'); pg.fill('input[name=email]', 'qa@rets.app'); pg.fill('input[name=senha]', SENHA)
        pg.click('button[type=submit]'); pg.wait_for_load_state()
        n = 0
        for w, h in ((1920, 1080), (1366, 768)):
            pg.set_viewport_size({'width': w, 'height': h})
            for t in TELAS:
                n += 1
                pg.goto(f'{BASE}/{t}'); pg.wait_for_load_state('networkidle')
                pg.screenshot(path=os.path.join(MID, f'captura-{n:02d}-{w}x{h}.png'))
        nav.close()

c = Rets(BASE); c.login(senha=SENHA)
resultado = {'data': datetime.datetime.now().strftime('%d/%m/%Y %H:%M'), 'cenario': 'A'}

pdf6, seg6, timing6, _ = c.exportar(6)
open(os.path.join(RES, 'relatorio-real-6.pdf'), 'wb').write(pdf6)
resultado['relatorio_6'] = {'bytes': len(pdf6), 'total_s': round(seg6, 2)}

imagens = sorted(glob.glob(os.path.join(MID, '*.png')))
resultado['midias_bytes'] = sum(os.path.getsize(f) for f in imagens)
rid = c.criar_relatorio(titulo='Teste de desempenho RNF06 — cenário A repetido (temporário)',
                        descricao='Relatório temporário para repetir a medição do RNF06; apagado ao fim do teste.',
                        pre_condicoes='Versão publicada na alwaysdata.', severidade='Baixa', status='Pendente',
                        projeto_id='4', ambiente_id='3')
resultado['relatorio_id'] = rid
try:
    for n in range(1, 5):
        c.add_passo(rid, f'Abrir as telas do grupo {n} e capturar 5 prints', 'Prints capturados',
                    'Prints capturados e anexados a este passo', 'Sucesso')
    passos = c.passos(rid)
    ups = []
    for i, img in enumerate(imagens):
        t = time.perf_counter(); c.upload(rid, img, f'Captura {i + 1} de 20', passos[i // 5 + 1]); ups.append(round(time.perf_counter() - t, 2))
    resultado['upload_s'] = ups
    medidas = []
    for rodada in range(1, 11):
        pdf, seg, timing, mem = c.exportar(rid)
        serv = float(re.search(r'dur=([\d.]+)', timing).group(1)) / 1000
        medidas.append({'rodada': rodada, 'servidor_s': round(serv, 3), 'total_s': round(seg, 2), 'pdf_bytes': len(pdf)})
        print(medidas[-1], flush=True)
        time.sleep(2)
    resultado['medidas'] = medidas
finally:
    r, corpo, _ = c.post(f'relatorio.php?id={rid}', {'acao': 'excluir_relatorio'})
    resultado['excluido'] = 'relatorio.php?id' not in r.geturl()
    print('relatório temporário excluído:', resultado['excluido'], r.geturl())
json.dump(resultado, open(os.path.join(RES, 'rnf06_repeticao.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
