# Material do TCC: scripts dos testes e resultados brutos

Material citado na monografia "Desenvolvimento de um sistema automatizado para geração de relatórios de
evidências em testes de software" (UEG, 2026). A versão do sistema usada nos testes é o commit `f402b3a`.

| Pasta | Conteúdo |
|---|---|
| `scripts-de-teste/` | Testes de 24/10/2026, entre eles a execução inválida do reteste do relatório 10 (`rets_testa_rets.py`) e a refeita (`refaz_r2_r3.py`), seção 5.5 |
| `testes-14-11/` | Carga do RNF03, vídeos do RNF05, fluxo no Firefox (RNF09) e registro do RNF07 |
| `testes-23-11/` | Repetição do RNF06, capturas da monografia e validação automatizada (`validacao/`, 10 execuções com PDFs e capturas) |
| `testes-05-12/` | Testes pedidos pela banca: CT28 a CT43 (`testes_banca*.py`), conferência dos PDFs da validação (`conferir_validacao.py`) e teste de restauração do backup (`restauracao_backup.sh`) |

## Como executar

    pip install -r tcc/requirements.txt

- Validação na versão publicada: `python tcc/testes-23-11/validacao/validacao.py`, com a senha de uma conta
  criada pelo administrador na variável de ambiente `RETS_SENHA` (nenhuma senha da versão publicada está no repositório).
- Conferência dos PDFs guardados: `python tcc/testes-05-12/conferir_validacao.py`.
- Casos CT28 a CT43: suba a cópia local (`iniciar.bat`, http://localhost:8000, usuário de demonstração
  `qa@rets.app` / `demo1234`, que só existe na base local) e rode `python tcc/testes-05-12/testes_banca.py`,
  `testes_banca2.py` e `testes_banca3.py`.

`php database/instalar.php --recriar` apaga a base local e a recria com os dados de demonstração: use só em
ambiente de demonstração.
