<?php

// A small site for RemotePictureTest: php -S 127.0.0.1:<port> router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$picture = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
if ($path === '/Lemon Pie.PNG' || $path === '/Lemon%20Pie.PNG' || $path === '/picture') {
    header('Content-Type: image/png');
    echo $picture;
} elseif ($path === '/moved') {
    header('Location: /picture', true, 302);
} elseif ($path === '/inside') {
    header('Location: http://inside.example:' . $_SERVER['SERVER_PORT'] . '/picture', true, 302);
} elseif ($path === '/circle') {
    header('Location: /circle', true, 302);
} elseif ($path === '/file') {
    header('Location: file:///etc/passwd', true, 302);
} elseif ($path === '/script.png') {
    header('Content-Type: image/png');
    echo '<?php echo 1;';
} elseif ($path === '/large') {
    header('Content-Type: image/png');
    echo $picture . str_repeat('x', 20_000);
} else {
    http_response_code(404);
    echo $picture;
}
