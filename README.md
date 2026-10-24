# RETS — Sistema Automatizado para Geração de Relatórios de Evidências em Testes de Software

Implementação do sistema descrito no TCC1 em **PHP** (puro, sem framework) com banco de
dados relacional **MySQL/MariaDB**. Roda localmente, direto pelo VS Code, sem depender de
nenhuma plataforma paga.

> O protótipo inicial foi feito no Base44 e depois migrado para React + TypeScript. Esta versão
> em PHP substitui as anteriores.

## Como rodar

**Jeito rápido (Windows):** dê dois cliques em `iniciar.bat` ou, no terminal do VS Code:

```bat
.\iniciar.bat
```

O script:
1. inicia o MariaDB (`C:\mariadb\mariadb-11.8.9-winx64`) se ele ainda não estiver rodando;
2. roda `database/instalar.php`, que cria o banco `rets`, o usuário e as tabelas, e insere
   os dados de demonstração **só na primeira vez**;
3. sobe o servidor embutido do PHP em **http://localhost:8000** e abre o navegador.

Para parar, use `Ctrl+C` no terminal.

**Passo a passo manual** (se o PHP/MariaDB estiverem em outro lugar):

```bash
# 1. com o MariaDB/MySQL rodando na porta 3306:
php database/instalar.php

# 2. servidor de desenvolvimento (os limites de upload permitem vídeos de 100 MB):
php -d upload_max_filesize=110M -d post_max_size=120M -S localhost:8000 -t public
```

Para apagar tudo e voltar aos dados de demonstração: `php database/instalar.php --recriar`.

As credenciais do banco ficam em `app/config.php` (banco `rets`, usuário `rets`, senha `rets`).
O instalador usa o `root` do MariaDB, sem senha, só para criar o banco e o usuário.

## Login de demonstração

- **E-mail:** `qa@rets.app`
- **Senha:** `demo1234`

(já vêm preenchidos na tela de login). Também é possível criar uma conta nova em "Criar conta".

## Stack

- **PHP 8.2** (puro, sem framework): páginas renderizadas no servidor.
- **MySQL/MariaDB** via **PDO**: banco relacional, com chaves estrangeiras entre as
  entidades (ver `database/schema.sql`). Todas as consultas usam *prepared statements*.
- **HTML + CSS** puro (`public/assets/style.css`), sem build nem dependências de front-end.
- **FPDF 1.86** (`lib/fpdf/`): geração do PDF de evidências no servidor (RF04/RF05).
- **QRcode** (`lib/qrcode/`, LGPL, classe do TCPDF): QR code com o link de cada vídeo no PDF.
- **GD** (extensão do PHP): gera, no upload, a versão reduzida das imagens usada no PDF (RNF06).
- **password_hash / password_verify** (bcrypt): hash de senha verificado no servidor (RNF08).

Não usa Composer nem npm: basta ter PHP e MySQL/MariaDB.

## Onde cada requisito funcional foi implementado

| Código | Requisito (TCC1) | Onde está no código |
|---|---|---|
| RF01 | Cadastro de novos relatórios de bugs técnicos | CRUD completo: criar/editar em `public/relatorio_form.php` (com pré-condições; o autor é o usuário logado), listar em `public/index.php`, ver e excluir em `public/relatorio.php` + `app/repo.php` (`salvar_relatorio`, `excluir_relatorio`) |
| RF02 | Upload de imagens de evidências de falhas | `public/relatorio.php` (`processar_upload`) |
| RF03 | Upload de vídeos que demonstrem o erro | `public/relatorio.php` (mesmo `processar_upload`, detecta `video/mp4`) + `public/arquivo.php` (streaming) |
| RF04 | Compilar dados textuais e mídias em PDF | `app/pdf.php` (`gerar_pdf_relatorio`): autor, projeto, ambiente, pré-condições, passos com status, esperado x obtido e cada evidência logo abaixo do seu passo; vídeo entra como bloco com link e QR code |
| RF05 | Exportação/download do PDF estruturado | `public/exportar_pdf.php` (botão "Exportar PDF" no detalhe do relatório) |
| RF06 | Filtros de pesquisa para relatórios históricos | `public/index.php` + `app/repo.php` (`listar_relatorios`): título, projeto, severidade, status |
| RF07 | Autenticar usuário (cadastro, login/logout) | `app/auth.php` + `public/cadastro.php` / `public/login.php` / `public/logout.php` |
| RF08 | Gerenciar projetos (criar, editar, desativar) | `public/projetos.php`. Desativar é *soft delete* (`ativo = 0`) |
| RF09 | Passos de reprodução sequenciais vinculados ao relatório | `public/relatorio.php` (seção "Passos de reprodução") + tabela `passos`, com status (Não executado, Sucesso, Falha, Bloqueado) |
| RF10 | Registrar resultado esperado x resultado obtido por passo | Mesma seção: colunas `resultado_esperado` e `resultado_obtido`. Evidências podem ser anexadas a um passo (`evidencias.passo_id`, a classe AnexoPasso do TCC1) |
| RF11 | Gerenciar ambientes de execução (SO/navegador) | `public/ambientes.php` |
| RF12 | Legenda textual por evidência de imagem | Campo "Legenda" no upload, em `public/relatorio.php` |
| RF13 | Histórico cronológico de relatórios por projeto | `public/index.php`: lista ordenada por data + filtro por projeto |

## Requisitos não funcionais

- **RNF04** (persistência relacional estável): atendido com MySQL/MariaDB, tabelas InnoDB
  e integridade referencial por chaves estrangeiras. Passos e evidências são apagados em
  cascata com o relatório; projetos e ambientes em uso não podem ser apagados.
- **RNF05** (limites de mídia): imagens PNG/JPG até 10 MB e vídeos MP4 até 100 MB. O tipo
  é conferido pelo **conteúdo** do arquivo (`finfo`), não pela extensão.
- **RNF03** (listagem em menos de 3 s): medido na hospedagem em 24/10/2026, de 0,64 s a 1,10 s.
- **RNF06** (PDF com 20 mídias em até 10 s): a versão reduzida de cada imagem (JPEG de até 900 px)
  é gerada uma vez, no upload (`app/imagens.php`), e o PDF só a reaproveita. Medido na
  hospedagem com 20 capturas 3840x2160: geração no servidor caiu de 14,6–16,5 s para cerca de
  0,01 s (o tempo aparece no cabeçalho `Server-Timing` da resposta do PDF).
- **RNF07** (disponibilidade em nuvem): publicado na alwaysdata (plano Free) em
  https://rets-tcc.alwaysdata.net.
- **RNF08** (segurança da senha): bcrypt via `password_hash`, verificado no servidor, com
  regeneração do ID de sessão no login.
- Outras proteções: token CSRF em todos os formulários, escape de HTML (`e()`) contra XSS e
  evidências guardadas fora da pasta pública (`storage/`), entregues só para usuários
  logados por `public/arquivo.php`.

## Decisões de escopo (com o orientador, out/2026)

- **Perfis de usuário:** nenhum RF ou caso de uso do TCC1 fala de perfil ou permissão; o perfil
  saiu do diagrama de classes. Todos os usuários são analistas de QA.
- **Projetos:** compartilhados por todos os usuários (sem vínculo usuário–projeto).
- **AnexoPasso:** virou a chave estrangeira opcional `evidencias.passo_id`. Sem passo, a evidência
  fica ligada só ao relatório.
- **Vídeo no PDF:** vídeo não roda dentro de PDF; entra como bloco com nome, legenda, link e QR
  code para o vídeo no sistema (o link exige login). Miniatura de vídeo exigiria ffmpeg, fora do
  plano gratuito.

## Publicação e backup

- `bash deploy/publicar.sh`: envia a versão commitada por SSH e aplica as migrações do banco.
- `bash deploy/backup.sh`: copia o banco (mysqldump) e a pasta storage para
  `~/RETS-backups/AAAA-MM-DD/` e mostra o uso do espaço da hospedagem. Rodar uma vez por semana.

## Estrutura do projeto

```
app/                      # código da aplicação (fora do alcance do navegador)
  config.php              # configurações (banco, pastas)
  bootstrap.php           # carregado por todas as páginas: sessão + includes
  db.php                  # conexão PDO com o MySQL/MariaDB
  repo.php                # funções de CRUD de cada entidade
  auth.php                # login/logout (RF07) e proteção das páginas
  helpers.php             # constantes do domínio, CSRF, escape, formatação
  layout.php              # menu lateral + estrutura das telas
  imagens.php             # versão reduzida das imagens para o PDF (RNF06)
  pdf.php                 # geração do PDF (RF04)
database/
  schema.sql              # modelo relacional: 6 tabelas (usuarios, projetos, ambientes, relatorios, passos, evidencias)
  instalar.php            # cria banco/usuário/tabelas e popula a demonstração
  migrar.php              # atualiza bancos antigos com as colunas novas
  seed.php                # dados de demonstração
lib/fpdf/                 # biblioteca FPDF (licença livre)
lib/qrcode/               # gerador de QR code (LGPL, do TCPDF)
public/                   # raiz do servidor web: só isto fica acessível pelo navegador
  index.php               # lista + filtros (RF06/RF13)
  cadastro.php            # RF07 (criar conta)
  login.php, logout.php   # RF07
  projetos.php            # RF08
  ambientes.php           # RF11
  relatorio_form.php      # criar/editar relatório (RF01)
  relatorio.php           # passos + evidências (RF02, RF03, RF09, RF10, RF12)
  arquivo.php             # entrega das imagens/vídeos (com suporte a Range p/ vídeo)
  exportar_pdf.php        # download do PDF (RF05)
  assets/style.css
storage/evidencias/       # arquivos enviados (imagens/vídeos) e as versões *.pdf.jpg
deploy/                   # publicar.sh, configurar-hospedagem.sh e backup.sh
iniciar.bat               # sobe MariaDB + banco + servidor PHP
```
