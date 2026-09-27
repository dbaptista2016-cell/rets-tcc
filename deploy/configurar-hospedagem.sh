#!/bin/bash
# Roda NO SERVIDOR (alwaysdata), uma única vez: grava a senha do banco em
# app/config.local.php (fora do Git) e cria as tabelas com os dados de demonstração.
#
#     bash ~/rets/deploy/configurar-hospedagem.sh
set -e
cd "$(dirname "$0")/.."

read -r -p "Nome do banco [rets-tcc_rets]: " NOME
NOME=${NOME:-rets-tcc_rets}
read -r -p "Usuário do banco [rets-tcc]: " USUARIO
USUARIO=${USUARIO:-rets-tcc}
read -r -s -p "Senha do usuário do banco (não aparece ao digitar): " SENHA
echo

RETS_NOME="$NOME" RETS_USUARIO="$USUARIO" RETS_SENHA="$SENHA" php -r '
$c = ["db" => [
    "host" => "mysql-rets-tcc.alwaysdata.net", "porta" => 3306,
    "nome" => getenv("RETS_NOME"), "usuario" => getenv("RETS_USUARIO"), "senha" => getenv("RETS_SENHA"),
], "db_admin" => null];
file_put_contents("app/config.local.php", "<?php\n// Gerado por deploy/configurar-hospedagem.sh — não versionar.\nreturn " . var_export($c, true) . ";\n");
'
chmod 600 app/config.local.php
echo "Configuração gravada em app/config.local.php."

php database/instalar.php
