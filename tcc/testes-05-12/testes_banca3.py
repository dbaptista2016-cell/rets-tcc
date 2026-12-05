"""CT43 (pedido da banca por analogia ao RF08): RF11 - editar e remover um ambiente pela tela.
Roda na cópia local (http://localhost:8000, usuário de demonstração). Saída: resultados/testes_banca3.json"""
import re, json, os, sys, subprocess, datetime, requests
B = 'http://localhost:8000'
AQUI = os.path.dirname(os.path.abspath(__file__))
s = requests.Session()
tok = lambda html: re.search(r'name="csrf" value="(\w+)"', html).group(1)
s.post(B + '/login.php', data={'csrf': tok(s.get(B + '/login.php').text), 'email': 'qa@rets.app', 'senha': 'demo1234'})
h = s.get(B + '/ambientes.php').text
s.post(B + '/ambientes.php', data={'csrf': tok(h), 'acao': 'salvar', 'sistema_operacional': 'CT43 Linux', 'navegador': 'CT43 Firefox 150'})
h = s.get(B + '/ambientes.php').text
ids = re.findall(r'ambientes\.php\?editar=(\d+)', h)
novo = max(map(int, ids))
form = s.get(B + f'/ambientes.php?editar={novo}').text
pre = 'CT43 Linux' in form and 'CT43 Firefox 150' in form
s.post(B + '/ambientes.php', data={'csrf': tok(form), 'acao': 'salvar', 'id': novo, 'sistema_operacional': 'CT43 Ubuntu 24.04', 'navegador': 'CT43 Firefox 151'})
h = s.get(B + '/ambientes.php').text
editado = 'CT43 Ubuntu 24.04' in h and 'CT43 Firefox 151' in h and 'CT43 Firefox 150' not in h
s.post(B + '/ambientes.php', data={'csrf': tok(h), 'acao': 'remover', 'id': novo})
removido = 'CT43' not in s.get(B + '/ambientes.php').text
caso = {'caso': 'CT43', 'nome': 'RF11: editar e remover ambiente pela tela',
        'aprovado': pre and editado and removido,
        'detalhes': f'ambiente {novo} criado; formulário de edição veio preenchido: {pre}; '
                    f'depois de salvar, a lista mostra os novos valores e não o antigo: {editado}; '
                    f'ambiente sem relatório removido: {removido}'}
commit = subprocess.run(['git', '-C', os.path.expanduser('~/RETS-PHP'), 'rev-parse', '--short', 'HEAD'], capture_output=True, text=True).stdout.strip()
json.dump({'data': datetime.datetime.now().strftime('%d/%m/%Y %H:%M'), 'base': B, 'commit': commit, 'casos': [caso]},
          open(os.path.join(AQUI, 'resultados', 'testes_banca3.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print(json.dumps(caso, ensure_ascii=False))
