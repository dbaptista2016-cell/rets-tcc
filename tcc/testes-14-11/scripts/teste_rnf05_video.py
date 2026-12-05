"""RNF05 (vídeo MP4 de até 100 MB) testado na versão publicada, em 14/11/2026.

Os vídeos de teste são um MP4 real e pequeno (evidência do relatório 6) com um
bloco 'free' no fim: o formato ISO/MP4 manda o leitor ignorar esse bloco, então
o arquivo continua sendo um MP4 válido, só que do tamanho que se quer testar.
Usa um relatório temporário, apagado no fim (os arquivos saem junto, RN09).
"""
import sys, os, re, json, time, struct, datetime
AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(AQUI, '..', '..', 'fonte-entrega-24-10', 'scripts-de-teste'))
from rets_cli import Rets

BASE = 'https://rets-tcc.alwaysdata.net'
MP4_BASE = r'C:\Users\Daniel Baptista\RETS-PHP\storage\evidencias\4f66bfce86684554614183a40b34b854.mp4'
TMP = os.path.join(os.environ.get('TEMP', '.'), 'rets-rnf05'); os.makedirs(TMP, exist_ok=True)
LIMITE = 100 * 1024 * 1024  # 104.857.600 bytes, igual a LIMITE_VIDEO_BYTES do sistema

def mp4_com_tamanho(nome, total):
    base = open(MP4_BASE, 'rb').read()
    resto = total - len(base)
    caminho = os.path.join(TMP, nome)
    with open(caminho, 'wb') as f:
        f.write(base)
        f.write(struct.pack('>I', resto) + b'free')
        bloco = b'\0' * (1 << 20)
        falta = resto - 8
        while falta > 0:
            f.write(bloco[:min(falta, len(bloco))]); falta -= len(bloco)
    assert os.path.getsize(caminho) == total
    return caminho

casos = [
    ('perto do limite (deve aceitar)', 'video-99mb.mp4', LIMITE - 512 * 1024),
    ('pouco acima do limite (deve recusar)', 'video-101mb.mp4', LIMITE + 1024 * 1024),
    ('acima do limite do servidor, 125 MB (deve recusar)', 'video-125mb.mp4', 125 * 1024 * 1024),
]
c = Rets(BASE); c.login()
_, form, _ = c.get('relatorio_form.php')
amb = re.search(r'name="ambiente_id"[^>]*>\s*<option value="(\d+)"', form.decode()).group(1)
rid = c.criar_relatorio(titulo='temp RNF05 vídeo', descricao='temporário', pre_condicoes='', severidade='Baixa',
                        status='Pendente', projeto_id='2', ambiente_id=amb)
res = {'data': datetime.datetime.now().strftime('%d/%m/%Y %H:%M'), 'base': BASE, 'limite_bytes': LIMITE, 'casos': []}
try:
    for desc, nome, tam in casos:
        arq = mp4_com_tamanho(nome, tam)
        t = time.perf_counter()
        try:
            c.upload(rid, arq, desc); saida = 'ACEITO: Evidência anexada.'
        except RuntimeError as e:
            saida = f'RECUSADO: {e}'
        seg = round(time.perf_counter() - t, 1)
        res['casos'].append({'caso': desc, 'arquivo': nome, 'bytes': tam, 'MB': round(tam / 1048576, 2),
                             'resultado': saida, 'tempo_envio_s': seg})
        print(res['casos'][-1], flush=True)
        os.remove(arq)
    _, pag, _ = c.get(f'relatorio.php?id={rid}')
    res['videos_no_relatorio'] = pag.decode().count('<video ')
finally:
    c.post(f'relatorio.php?id={rid}', {'acao': 'excluir_relatorio'})
    res['relatorio_temporario_apagado'] = rid
json.dump(res, open(os.path.join(AQUI, '..', 'resultados', 'rnf05_video.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print(json.dumps(res, ensure_ascii=False, indent=1))
