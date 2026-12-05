"""RNF03 (listagem em até 3 s) com carga de 500 relatórios, na versão publicada, 14/11/2026.
Antes: bash deploy/backup.sh. A carga é criada por script na hospedagem, medida
pela tela (como o usuário) e pela consulta no servidor, e apagada no fim."""
import sys, os, re, json, time, datetime, subprocess
AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(AQUI, '..', '..', 'fonte-entrega-24-10', 'scripts-de-teste'))
from rets_cli import Rets
BASE = 'https://rets-tcc.alwaysdata.net'
SSH = ['ssh', '-i', os.path.expanduser('~/.ssh/alwaysdata_rets'), 'rets-tcc@ssh-rets-tcc.alwaysdata.net']
PHP = open(os.path.join(AQUI, 'carga_rnf03.php'), 'rb').read()

def servidor(acao):
    r = subprocess.run(SSH + [f'cat > /tmp/c.php && php /tmp/c.php {acao}; rm -f /tmp/c.php'], input=PHP, capture_output=True)
    assert r.returncode == 0, r.stderr.decode()
    return json.loads(r.stdout.decode().strip().splitlines()[-1])

c = Rets(BASE); c.login()
def medir_tela(rotulo, pid=None):
    filtros = {'sem filtro': 'index.php', 'texto "formulário 4"': 'index.php?q=formul%C3%A1rio+4',
               'severidade Alta': 'index.php?severidade=Alta'}
    if pid: filtros['projeto + status Pendente'] = f'index.php?projeto={pid}&status=Pendente'
    out = {}
    for nome, url in filtros.items():
        rodadas = []
        falhas = []
        while len(rodadas) < 3:
            try:
                _, corpo, seg = c.get(url)
            except Exception as e:  # conexão interrompida: registra e repete a rodada
                falhas.append(type(e).__name__); print('falha de conexão:', e.__class__.__name__, flush=True)
                if len(falhas) > 3: raise
                time.sleep(2); continue
            m = re.search(r'(\d+) de (\d+) relat', corpo.decode())
            rodadas.append({'total_s': round(seg, 3), 'kb': round(len(corpo) / 1024, 1), 'mostrados': m.group(1) if m else '?'})
            time.sleep(1)
        out[nome] = {'rodadas': rodadas, 'falhas_de_conexao': falhas}
        print(rotulo, nome, rodadas, flush=True)
    return out

res = {'data': datetime.datetime.now().strftime('%d/%m/%Y %H:%M'), 'base': BASE, 'meta_s': 3}
res['antes_6_relatorios'] = medir_tela('6')
carga = servidor('criar'); res['carga'] = carga; print(carga)
try:
    res['com_carga_tela'] = medir_tela(str(carga['total_relatorios']), carga['projeto'])
    res['com_carga_consulta_servidor_ms'] = servidor('consulta'); print(res['com_carga_consulta_servidor_ms'])
finally:
    res['limpeza'] = servidor('apagar'); print(res['limpeza'])
json.dump(res, open(os.path.join(AQUI, '..', 'resultados', 'rnf03_carga_500.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
