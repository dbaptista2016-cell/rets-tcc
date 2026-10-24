#!/bin/bash
# Roda NO SEU COMPUTADOR (Git Bash): envia a versão commitada do projeto para a
# hospedagem alwaysdata por SSH. Arquivos enviados pelos usuários (storage/) e o
# config.local.php do servidor são preservados.
#
#     bash deploy/publicar.sh
set -e
cd "$(dirname "$0")/.."

SERVIDOR="rets-tcc@ssh-rets-tcc.alwaysdata.net"
CHAVE="$HOME/.ssh/alwaysdata_rets"

if [ -n "$(git status --porcelain)" ]; then
    echo "Atenção: há alterações não commitadas; só o que está commitado será publicado."
fi

echo "Enviando $(git rev-parse --short HEAD)..."
git archive --format=tar HEAD | ssh -i "$CHAVE" "$SERVIDOR" '
    set -e
    mkdir -p ~/rets && tar -x -C ~/rets
    mkdir -p ~/rets/storage/evidencias
    # O site da alwaysdata serve a pasta ~/www: ela passa a apontar para rets/public.
    if [ ! -L ~/www ]; then
        [ -e ~/www ] && mv ~/www ~/www.original
        ln -s ~/rets/public ~/www
    fi
    # Aplica as migrações do banco (database/migrar.php), se o banco já foi configurado.
    if [ -f ~/rets/app/config.local.php ]; then
        php ~/rets/database/instalar.php
    fi
    echo "Publicado em ~/rets."
'
echo "Pronto: https://rets-tcc.alwaysdata.net"
