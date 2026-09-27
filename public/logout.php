<?php
// RF07 — logout (encerra a sessão).

require __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    fazer_logout();
}
redirecionar('login.php');
