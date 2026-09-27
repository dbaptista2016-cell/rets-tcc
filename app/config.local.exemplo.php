<?php
// Modelo de configuração para a hospedagem. O arquivo real, config.local.php,
// é criado no servidor pelo script configurar-hospedagem.sh e NÃO vai para o Git.

return [
    'db' => [
        'host'    => 'mysql-rets-tcc.alwaysdata.net',
        'porta'   => 3306,
        'nome'    => 'rets-tcc_rets',
        'usuario' => 'rets-tcc',
        'senha'   => 'SENHA_DO_BANCO',
    ],
    // Na hospedagem o banco e o usuário são criados pelo painel.
    'db_admin' => null,
];
