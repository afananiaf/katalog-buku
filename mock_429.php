<?php
http_response_code(429);
header('Content-Type: application/json');
header('Retry-After: 1');
echo json_encode(['error' => 'Too Many Requests (mock uji T3 Katalog Buku)']);
