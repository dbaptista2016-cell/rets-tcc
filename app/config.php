<?php
// Configurações do RETS. Ajuste aqui se o banco estiver em outro
// host/porta ou com outro usuário.

return [
    // RNF04 — persistência em banco relacional (MySQL/MariaDB).
    'db' => [
        'host'    => '127.0.0.1',
        'porta'   => 3306,
        'nome'    => 'rets',
        'usuario' => 'rets',
        'senha'   => 'rets',
    ],

    // Usuário administrador do MariaDB, usado apenas pelo instalador
    // (database/instalar.php) para criar o banco e o usuário acima.
    'db_admin' => [
        'usuario' => 'root',
        'senha'   => '',
    ],

    // Pasta onde os arquivos de evidência (imagens/vídeos) são gravados.
    // Fica fora de public/ para que só usuários logados consigam baixá-los.
    'pasta_evidencias' => __DIR__ . '/../storage/evidencias',

    'fuso_horario' => 'America/Sao_Paulo',
];
