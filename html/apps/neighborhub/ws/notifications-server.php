<?php
/**
 * WebSocket Notification Server
 * 
 * Lightweight WebSocket server for real-time notifications
 * No external dependencies required - uses PHP sockets directly
 * 
 * To run:
 *   php html/apps/neighborhub/ws/notifications-server.php
 * 
 * Or via Docker:
 *   docker exec mediabrainapp-mediabrain-app-1 php /var/www/cloudeats.app.local/html/apps/neighborhub/ws/notifications-server.php
 * 
 * Configuration:
 *   - PORT: 8080 (must be accessible from browser/frontend)
 *   - LISTEN: 0.0.0.0 (all interfaces)
 *   - PROTOCOL: WebSocket (RFC 6455)
 */

// Configuration
define('WS_HOST', '0.0.0.0');
define('WS_PORT', 8080);
define('WS_MAX_CONNECTIONS', 100);
define('WS_FRAME_SIZE', 65536);

// Error handling
error_reporting(E_ALL);
set_error_handler(function($errno, $errstr) {
    error_log("[WebSocket] Error: $errstr");
});

// Global connection state
$clients = array();
$sockets = array();

/**
 * Create a listening socket
 */
function createSocket() {
    $socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
    if (!$socket) {
        die("Failed to create socket: " . socket_strerror(socket_last_error()) . "\n");
    }

    socket_set_option($socket, SOL_SOCKET, SO_REUSEADDR, 1);
    
    if (!socket_bind($socket, WS_HOST, WS_PORT)) {
        die("Failed to bind socket: " . socket_strerror(socket_last_error()) . "\n");
    }

    if (!socket_listen($socket, 5)) {
        die("Failed to listen on socket: " . socket_strerror(socket_last_error()) . "\n");
    }

    echo "[WebSocket] Server listening on " . WS_HOST . ":" . WS_PORT . "\n";
    return $socket;
}

/**
 * Perform WebSocket handshake
 */
function handleHandshake($socket, $data) {
    $lines = explode("\r\n", $data);
    $key = null;

    foreach ($lines as $line) {
        if (strpos($line, 'Sec-WebSocket-Key:') === 0) {
            $key = trim(substr($line, 18));
            break;
        }
    }

    if (!$key) {
        return false;
    }

    $acceptKey = base64_encode(pack('H*', sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11')));
    
    $response = "HTTP/1.1 101 Switching Protocols\r\n";
    $response .= "Upgrade: websocket\r\n";
    $response .= "Connection: Upgrade\r\n";
    $response .= "Sec-WebSocket-Accept: $acceptKey\r\n\r\n";

    socket_write($socket, $response, strlen($response));
    return true;
}

/**
 * Encode WebSocket frame
 */
function encodeFrame($data) {
    $b1 = 0x80 | 0x01; // FIN + TEXT
    $length = strlen($data);

    if ($length <= 125) {
        $header = pack('CC', $b1, $length);
    } elseif ($length <= 0xffff) {
        $header = pack('CCn', $b1, 126, $length);
    } else {
        $header = pack('CCNN', $b1, 127, $length);
    }

    return $header . $data;
}

/**
 * Decode WebSocket frame
 */
function decodeFrame($data) {
    $bytes = array_values(unpack('C*', $data));
    $b1 = $bytes[0];
    $b2 = $bytes[1];
    
    $final = ($b1 & 0x80) == 0x80;
    $opcode = $b1 & 0x0f;
    $masked = ($b2 & 0x80) == 0x80;
    $payloadLength = $b2 & 0x7f;

    $i = 2;
    if ($payloadLength == 126) {
        $payloadLength = unpack('n', substr($data, $i, 2))[1];
        $i += 2;
    } elseif ($payloadLength == 127) {
        $payloadLength = unpack('N', substr($data, $i, 4))[1];
        $i += 4;
    }

    $mask = '';
    if ($masked) {
        $mask = substr($data, $i, 4);
        $i += 4;
    }

    $payload = substr($data, $i, $payloadLength);
    
    if ($masked) {
        for ($j = 0; $j < $payloadLength; $j++) {
            $payload[$j] = chr(ord($payload[$j]) ^ ord($mask[$j % 4]));
        }
    }

    return array(
        'final' => $final,
        'opcode' => $opcode,
        'payload' => $payload
    );
}

/**
 * Broadcast notification to subscribed users
 */
function broadcastNotification($notification) {
    global $clients, $sockets;

    $message = json_encode(array(
        'type' => 'notification',
        'data' => $notification
    ));

    $frame = encodeFrame($message);

    foreach ($clients as $clientId => $client) {
        // Send to users subscribed to this notification
        if (isset($client['subscribed_to']) && 
            $client['subscribed_to'] == $notification['recipient_id']) {
            
            if (isset($sockets[$clientId])) {
                @socket_write($sockets[$clientId], $frame);
            }
        }
    }
}

/**
 * Send message to specific client
 */
function sendToClient($clientId, $message) {
    global $sockets;

    if (!isset($sockets[$clientId])) {
        return false;
    }

    $frame = encodeFrame(json_encode($message));
    return @socket_write($sockets[$clientId], $frame) > 0;
}

/**
 * Remove disconnected client
 */
function removeClient($clientId) {
    global $clients, $sockets;

    if (isset($sockets[$clientId])) {
        @socket_close($sockets[$clientId]);
        unset($sockets[$clientId]);
    }

    if (isset($clients[$clientId])) {
        unset($clients[$clientId]);
    }

    echo "[WebSocket] Client $clientId disconnected\n";
}

/**
 * Main server loop
 */
function runServer() {
    global $clients, $sockets;

    $listener = createSocket();
    $sockets['listener'] = $listener;
    $clientCounter = 0;

    echo "[WebSocket] Server started. Waiting for connections...\n";

    while (true) {
        $reads = $sockets;
        $writes = null;
        $exceptions = null;

        if (socket_select($reads, $writes, $exceptions, 1) < 1) {
            continue;
        }

        // Handle new connections
        if (in_array($listener, $reads)) {
            if (count($clients) >= WS_MAX_CONNECTIONS) {
                $newSocket = socket_accept($listener);
                socket_close($newSocket);
                continue;
            }

            $clientSocket = socket_accept($listener);
            if (!$clientSocket) {
                continue;
            }

            $clientId = 'client_' . (++$clientCounter);
            $clients[$clientId] = array(
                'socket_id' => $clientId,
                'handshake' => false,
                'subscribed_to' => null,
                'connected_at' => time()
            );
            $sockets[$clientId] = $clientSocket;

            echo "[WebSocket] New connection: $clientId\n";

            // Read handshake
            $data = '';
            while (strlen($data) < 2048) {
                $chunk = @socket_read($clientSocket, 2048 - strlen($data));
                if (!$chunk) {
                    break;
                }
                $data .= $chunk;
                if (strpos($data, "\r\n\r\n") !== false) {
                    break;
                }
            }

            if (handleHandshake($clientSocket, $data)) {
                $clients[$clientId]['handshake'] = true;
                echo "[WebSocket] Handshake complete for $clientId\n";
            }

            // Remove listener from reads
            unset($reads[array_search($listener, $reads)]);
        }

        // Handle incoming messages from clients
        foreach ($reads as $clientSocket) {
            $clientId = array_search($clientSocket, $sockets);
            if ($clientId === false || $clientId === 'listener') {
                continue;
            }

            $data = @socket_read($clientSocket, WS_FRAME_SIZE);

            if ($data === false || strlen($data) == 0) {
                removeClient($clientId);
                continue;
            }

            // Parse WebSocket frame
            if ($clients[$clientId]['handshake']) {
                $frame = decodeFrame($data);

                // Handle different opcodes
                if ($frame['opcode'] == 0x08) { // Close frame
                    removeClient($clientId);
                } elseif ($frame['opcode'] == 0x09) { // Ping frame
                    $pong = encodeFrame('', 0x0A);
                    @socket_write($clientSocket, $pong);
                } elseif ($frame['opcode'] == 0x01 || $frame['opcode'] == 0x00) { // Text or continuation
                    try {
                        $message = json_decode($frame['payload'], true);

                        if (isset($message['type'])) {
                            switch ($message['type']) {
                                case 'subscribe':
                                    if (isset($message['user_id'])) {
                                        $clients[$clientId]['subscribed_to'] = $message['user_id'];
                                        echo "[WebSocket] Client $clientId subscribed to user {$message['user_id']}\n";
                                        
                                        // Send confirmation
                                        sendToClient($clientId, array(
                                            'type' => 'subscribed',
                                            'user_id' => $message['user_id']
                                        ));
                                    }
                                    break;

                                case 'ping':
                                    sendToClient($clientId, array('type' => 'pong'));
                                    break;
                            }
                        }
                    } catch (Exception $e) {
                        error_log("[WebSocket] Error processing message: " . $e->getMessage());
                    }
                }
            }
        }

        // Check for stale connections
        foreach ($clients as $clientId => $client) {
            if (time() - $client['connected_at'] > 3600) { // 1 hour timeout
                removeClient($clientId);
            }
        }
    }
}

// Run server if executed directly
if (php_sapi_name() === 'cli') {
    runServer();
} else {
    // If accessed via HTTP, return status
    header('Content-Type: application/json');
    echo json_encode(array(
        'status' => 'WebSocket server not running',
        'instructions' => 'Run: php html/apps/neighborhub/ws/notifications-server.php'
    ));
}
?>
