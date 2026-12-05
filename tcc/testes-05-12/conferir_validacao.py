"""Conferência adicional dos 10 PDFs da validação de 23/11 (pedido da banca, 05/12/2026).
1. cada uma das três imagens está abaixo do passo esperado (2, 3 e 4) e com a legenda esperada;
2. o QR code do vídeo é decodificado e comparado com o link do vídeo no PDF;
3. a sequência de seções é comparada com a sequência esperada, item a item.
Uso: python conferir_validacao.py <pasta resultados da validação>"""
import sys, os, re, glob, json, io
import fitz, zxingcpp
from PIL import Image
sys.stdout = io.TextIOWrapper(sys.stdout.buffer, encoding='utf-8')
BASE = sys.argv[1]
LEGENDAS = {2: 'Formulário preenchido com nome e cidade acentuados', 3: 'Mensagem de sucesso com o nome correto',
            4: 'Lista de clientes com o nome e a cidade com caracteres trocados'}
ESPERADA = ['RELATÓRIO DE EVIDÊNCIAS DE TESTE', 'Projeto', 'Severidade', 'Ambiente', 'Status', 'Autor', 'Criado em',
            'Descrição do erro', 'Pré-condições', 'Passos de reprodução', 'Passo 1', 'Passo 2', 'Passo 3', 'Passo 4',
            'Vídeo — Evidência', 'Evidências gerais']
saida = []
for pdf in sorted(glob.glob(os.path.join(BASE, 'exec-*', 'relatorio.pdf'))):
    d = fitz.open(pdf); itens = []
    for pn, pg in enumerate(d):
        for b in pg.get_text('dict')['blocks']:
            if b['type'] == 0:
                itens.append((pn, b['bbox'][1], 't', ' '.join(s['text'] for l in b['lines'] for s in l['spans']).strip()))
        for inf in pg.get_image_info(xrefs=True):
            itens.append((pn, inf['bbox'][1], 'i', ''))
    itens.sort(key=lambda x: (x[0], x[1]))
    passo, imgs = None, []
    for k, (pn, y, tp, t) in enumerate(itens):
        if tp == 't':
            m = re.match(r'Passo (\d)\b', t)
            if m: passo = int(m.group(1))
            if t.startswith(('Vídeo', 'Evidências gerais')): passo = None
        else:
            leg = next((x[3] for x in itens[k + 1:] if x[2] == 't'), '')
            imgs.append((passo, leg))
    imagens_ok = len(imgs) == 3 and all(any(p == n and LEGENDAS[n] in l for p, l in imgs) for n in LEGENDAS)
    # QR: página do vídeo renderizada em 200 dpi e decodificada
    pg = next(p for p in d if 'Vídeo — Evidência' in p.get_text())
    pix = pg.get_pixmap(dpi=200); img = Image.open(io.BytesIO(pix.tobytes('png')))
    qrs = [r.text for r in zxingcpp.read_barcodes(img)]
    links = [l.get('uri', '') for p in d for l in p.get_links()]
    link_video = next((u for u in links if 'arquivo.php?id=' in u), '')
    qr_ok = bool(qrs) and qrs[0] == link_video
    # sequência de seções
    texto = '\n'.join(p.get_text() for p in d)
    pos, faltando, ordem_ok = -1, [], True
    for r in ESPERADA:
        i = texto.find(r)
        if i < 0: faltando.append(r); continue
        if i < pos: ordem_ok = False
        pos = i
    seq_ok = not faltando and ordem_ok
    e = os.path.basename(os.path.dirname(pdf))
    saida.append({'execucao': e, 'imagens_no_passo_certo': imagens_ok, 'qr_decodificado': qrs[0] if qrs else None,
                  'link_do_video': link_video, 'qr_igual_ao_link': qr_ok, 'secoes_faltando': faltando,
                  'ordem_igual_a_esperada': ordem_ok})
    print(f'{e}: imagens {"OK" if imagens_ok else "FALHA"} | QR {"OK" if qr_ok else "FALHA"} ({qrs[0] if qrs else "-"}) | '
          f'seções {"16/16 na ordem" if seq_ok else ("faltando " + str(faltando))}')
json.dump(saida, open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'resultados', 'conferencia_validacao.json'), 'w',
          encoding='utf-8'), ensure_ascii=False, indent=1)
print('TUDO OK' if all(s['imagens_no_passo_certo'] and s['qr_igual_ao_link'] and not s['secoes_faltando'] and s['ordem_igual_a_esperada'] for s in saida) else 'HÁ FALHA')
