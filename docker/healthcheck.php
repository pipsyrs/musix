<?php

// Container health: Laravel's /up route on the port Caddy listens on.
$port = ltrim(getenv('SERVER_NAME') ?: ':8080', ':');

exit(@file_get_contents("http://127.0.0.1:{$port}/up") === false ? 1 : 0);
