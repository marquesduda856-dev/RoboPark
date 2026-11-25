<?php
/* email.php - envio de e-mail por SMTP, em PHP puro. */

// configuração de e-mail em uso
function configEmail(): array
{
    $arquivo = dirname(__DIR__) . '/config/email.local.php';
    $local   = is_file($arquivo) ? (require $arquivo) : [];
    $pega = function (string $chave, $padrao = '') use ($local) {
        $env = getenv('MAIL_' . strtoupper($chave));
        if ($env !== false && $env !== '') return $env;
        return $local[$chave] ?? $padrao;
    };

    $usuario = trim((string) $pega('username'));
    // senha de app do Google costuma ser copiada com espaços ("abcd efgh ijkl mnop"): tiramos
    $senha   = preg_replace('/\s+/', '', (string) $pega('password'));
    $criptografia = strtolower((string) $pega('encryption', 'tls'));

    return [
        'host'      => (string) $pega('host', 'smtp.gmail.com'),
        'porta'     => (int) $pega('port', 587),
        'cripto'    => in_array($criptografia, ['tls', 'ssl'], true) ? $criptografia : '',
        'usuario'   => $usuario,
        'senha'     => $senha,
        'de'        => trim((string) $pega('from', $usuario)) ?: ($usuario ?: 'no-reply@labschedule.local'),
        'de_nome'   => (string) $pega('from_name', 'LabSchedule'),
        'verificar' => (string) $pega('verify_tls', '1') !== '0',
    ];
}

// o SMTP está configurado (tem conta e senha)?
function emailConfigurado(): bool
{
    $c = configEmail();
    return $c['usuario'] !== '' && $c['senha'] !== '';
}

// motivo do último envio que falhou (para o log e para o teste_email.php)
function ultimoErroEmail(?string $novo = null): string
{
    static $erro = '';
    if ($novo !== null) $erro = $novo;
    return $erro;
}

/* montagem da mensagem */

// tira quebras de linha (impede injetar cabeçalhos) e espaços das pontas
function limparCabecalho(string $texto): string
{
    return trim(preg_replace('/[\r\n]+/', ' ', $texto));
}

// texto com acento num cabeçalho (assunto, nome)
function cabecalhoUtf8(string $texto): string
{
    $texto = limparCabecalho($texto);
    return preg_match('/^[\x20-\x7E]*$/', $texto) ? $texto : '=?UTF-8?B?' . base64_encode($texto) . '?=';
}

// mensagem completa (cabeçalhos + corpo texto/HTML)
function montarMensagemEmail(string $de, string $deNome, string $para, string $paraNome, string $assunto, string $texto, string $html): string
{
    $limite = 'ls_' . bin2hex(random_bytes(12));
    $dominio = substr(strrchr($de, '@') ?: '@labschedule.local', 1);

    $cab = [
        'Date: ' . date('r'),
        'From: ' . cabecalhoUtf8($deNome) . ' <' . limparCabecalho($de) . '>',
        'To: ' . ($paraNome !== '' ? cabecalhoUtf8($paraNome) . ' ' : '') . '<' . limparCabecalho($para) . '>',
        'Subject: ' . cabecalhoUtf8($assunto),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $dominio . '>',
        'MIME-Version: 1.0',
        'X-Auto-Response-Suppress: All',
    ];

    $parte = function (string $tipo, string $conteudo): string {
        return 'Content-Type: ' . $tipo . "; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
             . chunk_split(base64_encode($conteudo), 76, "\r\n");
    };

    if ($html === '') {
        return implode("\r\n", $cab) . "\r\n" . $parte('text/plain', $texto);
    }
    $cab[] = 'Content-Type: multipart/alternative; boundary="' . $limite . '"';
    return implode("\r\n", $cab) . "\r\n\r\n"
         . '--' . $limite . "\r\n" . $parte('text/plain', $texto)
         . '--' . $limite . "\r\n" . $parte('text/html', $html)
         . '--' . $limite . "--\r\n";
}

/* conversa SMTP */

// lê a resposta do servidor (pode ter várias linhas "250-..." até "250 ...")
function smtpLer($fp): array
{
    $texto = '';
    while (($linha = fgets($fp, 1024)) !== false) {
        $texto .= $linha;
        if (strlen($linha) < 4 || $linha[3] !== '-') break;   // "250 " = última linha
    }
    if ($texto === '') {
        $meta = stream_get_meta_data($fp);
        throw new RuntimeException($meta['timed_out'] ? 'o servidor de e-mail demorou demais para responder' : 'o servidor de e-mail fechou a conexão');
    }
    return [(int) substr($texto, 0, 3), trim($texto)];
}

// manda um comando e confere o código esperado (um número ou uma lista)
function smtpComando($fp, ?string $comando, array|int $esperado, string $oculto = ''): string
{
    if ($comando !== null) fwrite($fp, $comando . "\r\n");
    [$codigo, $texto] = smtpLer($fp);
    if (!in_array($codigo, (array) $esperado, true)) {
        $mostrado = $oculto !== '' ? 'senha enviada' : (string) $comando;
        throw new RuntimeException('o servidor respondeu "' . preg_replace('/\s+/', ' ', $texto) . '" ao comando ' . strtok($mostrado, ' '));
    }
    return $texto;
}

// envia pela conta configurada
function smtpEnviar(array $c, string $para, string $mensagem): void
{
    $destino = ($c['cripto'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['porta'];
    $contexto = stream_context_create(['ssl' => [
        'verify_peer'      => $c['verificar'],
        'verify_peer_name' => $c['verificar'],
        'peer_name'        => $c['host'],
        'SNI_enabled'      => true,
    ]]);

    $fp = @stream_socket_client($destino, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $contexto);
    if (!$fp) {
        throw new RuntimeException('não consegui conectar em ' . $c['host'] . ':' . $c['porta'] . ' (' . ($errstr ?: 'erro ' . $errno) . '). O servidor pode estar bloqueando a porta de saída.');
    }
    stream_set_timeout($fp, 15);

    try {
        $eu = preg_replace('/[^A-Za-z0-9.-]/', '', gethostname() ?: 'labschedule') ?: 'labschedule';
        smtpComando($fp, null, 220);                       // saudação
        smtpComando($fp, 'EHLO ' . $eu, 250);

        if ($c['cripto'] === 'tls') {
            smtpComando($fp, 'STARTTLS', 220);
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('não consegui iniciar a conexão segura (TLS). Se o PHP local não tem os certificados, use MAIL_VERIFY_TLS=0.');
            }
            smtpComando($fp, 'EHLO ' . $eu, 250);
        }

        smtpComando($fp, 'AUTH LOGIN', 334);
        smtpComando($fp, base64_encode($c['usuario']), 334, 'x');
        try {
            smtpComando($fp, base64_encode($c['senha']), 235, 'x');
        } catch (RuntimeException $e) {
            throw new RuntimeException('o Gmail recusou o login (' . $e->getMessage() . '). Use uma SENHA DE APP (com verificação em duas etapas ligada), não a senha normal da conta.');
        }

        smtpComando($fp, 'MAIL FROM:<' . limparCabecalho($c['usuario']) . '>', 250);
        smtpComando($fp, 'RCPT TO:<' . limparCabecalho($para) . '>', [250, 251]);
        smtpComando($fp, 'DATA', 354);

        $corpo = preg_replace('/^\./m', '..', $mensagem);
        fwrite($fp, $corpo . "\r\n.\r\n");
        smtpComando($fp, null, 250);
        @fwrite($fp, "QUIT\r\n");
    } finally {
        @fclose($fp);
    }
}

/* função pública */

// envia um e-mail (texto + HTML opcional)
function enviarEmail(string $para, string $paraNome, string $assunto, string $texto, string $html = ''): bool
{
    ultimoErroEmail('');
    $para = limparCabecalho($para);
    if (filter_var($para, FILTER_VALIDATE_EMAIL) === false) {
        ultimoErroEmail('endereço de destino inválido');
        return false;
    }
    $c = configEmail();

    try {
        if (!emailConfigurado()) {
            // sem SMTP: tenta o mail() do PHP (só funciona onde há sendmail configurado)
            $msg = montarMensagemEmail($c['de'], $c['de_nome'], $para, $paraNome, $assunto, $texto, $html);
            [$cabecalhos, $corpo] = explode("\r\n\r\n", $msg, 2);
            $cabecalhos = preg_replace('/^(To|Subject): .*\r\n?/mi', '', $cabecalhos);
            if (!@mail($para, cabecalhoUtf8($assunto), $corpo, trim($cabecalhos))) {
                throw new RuntimeException('o e-mail não está configurado (defina MAIL_USERNAME e MAIL_PASSWORD) e o mail() do PHP não funcionou');
            }
            return true;
        }
        if (!function_exists('stream_socket_enable_crypto') || !extension_loaded('openssl')) {
            throw new RuntimeException('a extensão openssl do PHP não está ligada (necessária para o Gmail)');
        }
        $msg = montarMensagemEmail($c['de'], $c['de_nome'], $para, $paraNome, $assunto, $texto, $html);
        smtpEnviar($c, $para, $msg);
        return true;
    } catch (Throwable $e) {
        ultimoErroEmail($e->getMessage());
        error_log('LabSchedule e-mail: falha ao enviar — ' . $e->getMessage());
        return false;
    }
}
