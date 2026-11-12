<?php
require __DIR__ . '/init.php';

header('Location: ' . (usuarioLogado() ? 'home.php' : 'login.php'));
exit;