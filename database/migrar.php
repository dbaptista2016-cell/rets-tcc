<?php
// Atualiza bancos criados antes das colunas acrescentadas em out/2026
// (decisões do Quadro 6 com o orientador). Chamado pelo instalar.php
// depois do schema.sql: só altera o que ainda não existe, então pode
// rodar quantas vezes for preciso.

declare(strict_types=1);

function coluna_existe(string $tabela, string $coluna): bool
{
    $st = db()->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $st->execute([$tabela, $coluna]);
    return (int) $st->fetchColumn() > 0;
}

function migrar_banco(): void
{
    $pdo = db();

    // preCondicoes do relatório.
    if (!coluna_existe('relatorios', 'pre_condicoes')) {
        $pdo->exec("ALTER TABLE relatorios ADD COLUMN pre_condicoes TEXT NOT NULL DEFAULT '' AFTER descricao");
        $pdo->exec('ALTER TABLE relatorios ALTER COLUMN pre_condicoes DROP DEFAULT');
        echo "Migração: relatorios.pre_condicoes criada.\n";
    }

    // criadoPor: relatórios antigos ficam com o primeiro usuário cadastrado como autor.
    if (!coluna_existe('relatorios', 'criado_por')) {
        $pdo->exec('ALTER TABLE relatorios ADD COLUMN criado_por INT UNSIGNED NULL AFTER ambiente_id');
        $pdo->exec('UPDATE relatorios SET criado_por = (SELECT MIN(id) FROM usuarios)');
        $pdo->exec('ALTER TABLE relatorios MODIFY criado_por INT UNSIGNED NOT NULL');
        $pdo->exec('ALTER TABLE relatorios ADD CONSTRAINT fk_relatorios_autor
                     FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE RESTRICT');
        echo "Migração: relatorios.criado_por criada.\n";
    }

    // Status do passo.
    if (!coluna_existe('passos', 'status')) {
        $pdo->exec("ALTER TABLE passos ADD COLUMN status
                     ENUM('Não executado', 'Sucesso', 'Falha', 'Bloqueado') NOT NULL DEFAULT 'Não executado'
                     AFTER resultado_obtido");
        echo "Migração: passos.status criada.\n";
    }

    // AnexoPasso: evidência ligada (opcionalmente) a um passo.
    if (!coluna_existe('evidencias', 'passo_id')) {
        $pdo->exec('ALTER TABLE evidencias ADD COLUMN passo_id INT UNSIGNED NULL AFTER relatorio_id');
        $pdo->exec('ALTER TABLE evidencias ADD CONSTRAINT fk_evidencias_passo
                     FOREIGN KEY (passo_id) REFERENCES passos (id) ON DELETE SET NULL');
        echo "Migração: evidencias.passo_id criada.\n";
    }
}
