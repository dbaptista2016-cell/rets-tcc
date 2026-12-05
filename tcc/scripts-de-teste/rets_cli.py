"""Cliente HTTP mínimo do RETS (usa as telas do próprio sistema, como um usuário)."""
import re, time, uuid, mimetypes, os, http.cookiejar, urllib.request, urllib.parse


class Rets:
    def __init__(self, base):
        self.base = base.rstrip('/')
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))

    def _req(self, path, data=None, headers=None):
        url = path if path.startswith('http') else f'{self.base}/{path}'
        req = urllib.request.Request(url, data=data, headers=headers or {})
        t = time.perf_counter()
        r = self.op.open(req, timeout=300)
        corpo = r.read()
        return r, corpo, time.perf_counter() - t

    def get(self, path):
        return self._req(path)

    def _csrf(self, html):
        return re.search(r'name="csrf" value="([0-9a-f]+)"', html).group(1)

    def post(self, path, campos, arquivo=None):
        _, corpo, _ = self.get(path)
        campos = dict(campos, csrf=self._csrf(corpo.decode()))
        if arquivo is None:
            return self._req(path, urllib.parse.urlencode(campos).encode())
        limite = uuid.uuid4().hex
        partes = []
        for k, v in campos.items():
            partes.append(f'--{limite}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
        nome = os.path.basename(arquivo)
        tipo = mimetypes.guess_type(nome)[0] or 'application/octet-stream'
        partes.append(f'--{limite}\r\nContent-Disposition: form-data; name="arquivo"; filename="{nome}"\r\nContent-Type: {tipo}\r\n\r\n'.encode())
        partes.append(open(arquivo, 'rb').read())
        partes.append(f'\r\n--{limite}--\r\n'.encode())
        return self._req(path, b''.join(partes), {'Content-Type': f'multipart/form-data; boundary={limite}'})

    def login(self, email='qa@rets.app', senha='demo1234'):
        r, corpo, _ = self.post('login.php', {'email': email, 'senha': senha})
        assert 'login.php' not in r.geturl(), 'login falhou'

    def criar_relatorio(self, **d):
        r, corpo, _ = self.post('relatorio_form.php', d)
        m = re.search(r'relatorio\.php\?id=(\d+)', r.geturl())
        assert m, corpo.decode()[:2000]
        return int(m.group(1))

    def add_passo(self, rid, acao, esperado, obtido, status):
        self.post(f'relatorio.php?id={rid}', {'acao': 'adicionar_passo', 'acao_passo': acao,
                  'resultado_esperado': esperado, 'resultado_obtido': obtido, 'status_passo': status})

    def passos(self, rid):
        _, corpo, _ = self.get(f'relatorio.php?id={rid}')
        return {int(n): int(i) for i, n in re.findall(r'<option value="(\d+)">Passo (\d+)</option>', corpo.decode())}

    def upload(self, rid, caminho, legenda='', passo_id=''):
        r, corpo, _ = self.post(f'relatorio.php?id={rid}', {'acao': 'enviar_evidencia', 'legenda': legenda,
                                'passo_id': passo_id}, arquivo=caminho)
        html = corpo.decode()
        if 'Evidência anexada' not in html:
            erro = re.search(r'flash-erro">([^<]+)', html)
            raise RuntimeError(erro.group(1) if erro else 'upload falhou')

    def exportar(self, rid):
        r, corpo, seg = self.get(f'exportar_pdf.php?id={rid}')
        return corpo, seg, r.headers.get('Server-Timing'), r.headers.get('X-RETS-Memoria-Pico')
