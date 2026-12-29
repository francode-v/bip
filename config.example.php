<?php

declare(strict_types=1);

/**
 * Copia este archivo como config.php si prefieres configurar Bip Simple
 * sin variables de entorno ni archivo .env (útil en cPanel / ea-php84).
 *
 * Las variables de entorno y .env tienen prioridad sobre este archivo.
 */
return [
    'SENDER_USER' => 'emisor',
    'SENDER_PASS' => 'cambia-esta-contrasena',
    'ALLOWED_IP' => '127.0.0.1', // IP real de tu oficina, o '*' solo para pruebas
    'TRUST_PROXY' => false,      // true solo detrás de un proxy inverso confiable
    'MESSAGE_FILE' => './data/message.json',
];
