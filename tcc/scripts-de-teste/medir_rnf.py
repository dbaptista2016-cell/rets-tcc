"""RNF06 (PDF com 20 mídias em até 10 s) e RNF03 (listagem em até 3 s), medidos na hospedagem."""
import sys, os, glob, json, re, time, datetime
SP = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, SP)
from rets_cli import Rets

BASE = 'https://rets-tcc.alwaysdata.net'
c = Rets(BASE); c.login()
saida = os.path.join(SP, 'rnf06'); os.makedirs(saida, exist_ok=True)
resultado = {'data': datetime.datetime.now().strftime('%d/%m/%Y %H:%M'), 'cenarios': [], 'rnf03': []}

cenarios = [('A', 'rnf06_midias', '20 capturas de tela 1920x1080 e 1366x768 (PNG)'),
            ('B', 'rnf06_midias_2x', '20 capturas de tela em alta resolução 3840x2160 e 2732x1536 (PNG)')]
for nome, pasta, desc in cenarios:
    imagens = sorted(glob.glob(os.path.join(SP, pasta, '*.png')))
    rid = c.criar_relatorio(titulo=f'Teste de desempenho RNF06 — cenário {nome}: 20 mídias',
                            descricao=f'Relatório montado para medir o tempo de geração do PDF na hospedagem (RNF06): {desc}, '
                                      'distribuídas em 4 passos com 5 evidências cada.',
                            pre_condicoes='Versão publicada na alwaysdata (plano Free: 256 MB de RAM e 1/4 de CPU).',
                            severidade='Baixa', status='Pendente', projeto_id='2', ambiente_id='3')
    for n in range(1, 5):
        c.add_passo(rid, f'Abrir as telas do grupo {n} e capturar 5 prints', 'Prints capturados',
                    'Prints capturados e anexados a este passo', 'Sucesso')
    passos = c.passos(rid)
    for i, img in enumerate(imagens):
        c.upload(rid, img, f'Captura {i + 1} de 20', passos[i // 5 + 1])
    tamanho_midias = sum(os.path.getsize(f) for f in imagens)
    medidas = []
    for rodada in range(1, 4):
        pdf, seg, timing, mem = c.exportar(rid)
        servidor = float(re.search(r'dur=([\d.]+)', timing).group(1)) / 1000
        open(os.path.join(saida, f'cenario-{nome}-rodada-{rodada}.pdf'), 'wb').write(pdf)
        medidas.append({'rodada': rodada, 'servidor_s': round(servidor, 2), 'total_s': round(seg, 2),
                        'memoria_pico': mem, 'pdf_bytes': len(pdf)})
        print(nome, medidas[-1], flush=True)
        time.sleep(2)
    resultado['cenarios'].append({'cenario': nome, 'descricao': desc, 'relatorio_id': rid,
                                  'midias_bytes': tamanho_midias, 'medidas': medidas})

# RNF03: tempo de carregamento da listagem de relatórios
for rodada in range(1, 4):
    r, corpo, seg = c.get('index.php')
    qtd = re.search(r'(\d+) de (\d+) relat', corpo.decode()).group(2)
    resultado['rnf03'].append({'rodada': rodada, 'total_s': round(seg, 3), 'relatorios': int(qtd), 'bytes': len(corpo)})
    print('RNF03', resultado['rnf03'][-1])
    time.sleep(1)
json.dump(resultado, open(os.path.join(saida, 'resultado.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
