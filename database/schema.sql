-- Modelo relacional do RETS — mapeia as 6 entidades do diagrama de
-- classes do TCC1: Relatório como núcleo agregador, com composição em
-- Passo/Evidência (ON DELETE CASCADE) e associação com Projeto/Ambiente
-- (ON DELETE RESTRICT: não dá para apagar um ambiente em uso).
-- A classe associativa AnexoPasso virou a chave estrangeira opcional
-- evidencias.passo_id (ver comentário na tabela evidencias).
--
-- Bancos criados antes dessas colunas são atualizados por database/migrar.php.

CREATE TABLE IF NOT EXISTS usuarios (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome        VARCHAR(120) NOT NULL,
    email       VARCHAR(180) NOT NULL,
    senha_hash  VARCHAR(255) NOT NULL,
    UNIQUE KEY uq_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS projetos (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome        VARCHAR(150) NOT NULL,
    descricao   TEXT NOT NULL,
    ativo       TINYINT(1) NOT NULL DEFAULT 1,
    criado_em   DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ambientes (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sistema_operacional  VARCHAR(100) NOT NULL,
    navegador            VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS relatorios (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo       VARCHAR(200) NOT NULL,
    descricao    TEXT NOT NULL,
    pre_condicoes TEXT NOT NULL,
    severidade   ENUM('Baixa', 'Média', 'Alta', 'Crítica') NOT NULL,
    status       ENUM('Pendente', 'Reprovado', 'Corrigido') NOT NULL,
    projeto_id   INT UNSIGNED NOT NULL,
    ambiente_id  INT UNSIGNED NOT NULL,
    criado_por   INT UNSIGNED NOT NULL,
    criado_em    DATETIME NOT NULL,
    KEY ix_relatorios_criado_em (criado_em),
    CONSTRAINT fk_relatorios_projeto  FOREIGN KEY (projeto_id)  REFERENCES projetos (id)  ON DELETE RESTRICT,
    CONSTRAINT fk_relatorios_ambiente FOREIGN KEY (ambiente_id) REFERENCES ambientes (id) ON DELETE RESTRICT,
    CONSTRAINT fk_relatorios_autor    FOREIGN KEY (criado_por)  REFERENCES usuarios (id)  ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS passos (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    relatorio_id        INT UNSIGNED NOT NULL,
    numero              INT UNSIGNED NOT NULL,
    acao                TEXT NOT NULL,
    resultado_esperado  TEXT NOT NULL,
    resultado_obtido    TEXT NOT NULL,
    status              ENUM('Não executado', 'Sucesso', 'Falha', 'Bloqueado') NOT NULL DEFAULT 'Não executado',
    KEY ix_passos_relatorio (relatorio_id, numero),
    CONSTRAINT fk_passos_relatorio FOREIGN KEY (relatorio_id) REFERENCES relatorios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- O arquivo em si fica em storage/evidencias/; aqui guardamos os metadados
-- e o nome do arquivo gravado em disco (coluna "arquivo").
-- passo_id (opcional) liga a evidência a um passo: é a classe associativa
-- AnexoPasso do TCC1. Sem passo, a evidência fica ligada só ao relatório;
-- se o passo for removido, ela volta a ser uma evidência geral (SET NULL).
CREATE TABLE IF NOT EXISTS evidencias (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    relatorio_id   INT UNSIGNED NOT NULL,
    passo_id       INT UNSIGNED NULL,
    tipo           ENUM('imagem', 'video') NOT NULL,
    legenda        VARCHAR(255) NOT NULL,
    nome_arquivo   VARCHAR(255) NOT NULL,
    mime_type      VARCHAR(100) NOT NULL,
    arquivo        VARCHAR(100) NOT NULL,
    tamanho_bytes  BIGINT UNSIGNED NOT NULL,
    criado_em      DATETIME NOT NULL,
    KEY ix_evidencias_relatorio (relatorio_id),
    CONSTRAINT fk_evidencias_relatorio FOREIGN KEY (relatorio_id) REFERENCES relatorios (id) ON DELETE CASCADE,
    CONSTRAINT fk_evidencias_passo     FOREIGN KEY (passo_id)     REFERENCES passos (id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
