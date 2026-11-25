<?php
/* index.php - porta de entrada: manda para o login ou para o início. */

require __DIR__ . '/init.php';

header('Location: ' . (usuarioLogado() ? 'home.php' : 'login.php'));
exit;