<?php
require 'db_config.php';
date_default_timezone_set('America/Guatemala');

/**
 * Función para extraer detalles del cliente de un texto usando expresiones regulares.
 */
function extract_customer_details($text, $conn, $conversation_id) {
    $updates = [];
    $params = [];
    $types = '';

    // 1. Extraer Número de Teléfono (8 dígitos)
    if (preg_match('/(?<!\w)(\d{4}[\s-]?\d{4})(?!\w|\d)/', $text, $matches)) {
        $phone = preg_replace('/[\s-]/', '', $matches[1]);
        $updates[] = "customer_phone = ?";
        $params[] = $phone;
        $types .= 's';
    }

    // 2. Extraer Correo Electrónico
    if (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $text, $matches)) {
        $updates[] = "customer_email = ?";
        $params[] = $matches[0];
        $types .= 's';
    }

    // 3. Extraer Forma de Pago (palabras clave)
    $payment_keywords = ['efectivo', 'transferencia', 'depósito', 'tarjeta', 'contra entrega', 'al recibir', 'efectivo'];
    if (preg_match('/(' . implode('|', $payment_keywords) . ')/i', $text, $matches)) {
        $updates[] = "payment_method = ?";
        $params[] = ucfirst(strtolower($matches[0])); // Capitaliza el resultado, ej: "Transferencia"
        $types .= 's';
    }

    // 4. Extraer Dirección (busca palabras clave)
    $address_keywords = ['zona', 'calle', 'avenida', 'colonia', 'aldea', 'apartamento', 'casa', 'edificio', 'envío a'];
    if (preg_match('/(' . implode('|', $address_keywords) . ')\s*[:\s]*([a-zA-Z0-9\s.,áéíóúÁÉÍÓÚñÑ#\-]+)/i', $text, $matches)) {
        // Tomamos una porción generosa del texto que sigue a la palabra clave
        $full_match = substr($text, strpos($text, $matches[0]));
        $updates[] = "customer_address = ?";
        $params[] = trim($full_match);
        $types .= 's';
    }

    // 5. Extraer Nombre y Apellido (un patrón más simple basado en palabras clave)
    $name_keywords = ['mi nombre es', 'me llamo', 'nombre completo', 'recibe'];
     if (preg_match('/(' . implode('|', $name_keywords) . ')\s*:?\s*([A-ZÁÉÍÓÚÑ][a-záéíóúñ]+(\s+[A-ZÁÉÍÓÚÑ][a-záéíóúñ]+)+)/i', $text, $matches)) {
        $updates[] = "customer_name = ?";
        $params[] = trim($matches[2]);
        $types .= 's';
    }


    // Si encontramos algo, actualizamos la base de datos
    if (!empty($updates)) {
        $sql = "UPDATE conversations SET " . implode(', ', $updates) . " WHERE id = ?";
        $types .= 'i';
        $params[] = $conversation_id;

        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->close();
    }
}


// --- LÓGICA PRINCIPAL DEL WEBHOOK (MODIFICADA) ---

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if ($data && isset($data['sender_id'])) {
    $sender_id = $data['sender_id'];
    $sender_name = $data['sender_name'] ?? 'Usuario Instagram';
    $timestamp = date('Y-m-d H:i:s');
    $incoming_text = $data['message_text'] ?? '';

    // Obtenemos o creamos la conversación
    $stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ?");
    $stmt_conv->bind_param("s", $sender_id);
    $stmt_conv->execute();
    $result = $stmt_conv->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $conversation_id = $row['id'];
        $stmt_update = $conn->prepare("UPDATE conversations SET last_updated = NOW(), last_message_from_user = TRUE WHERE id = ?");
        $stmt_update->bind_param("i", $conversation_id);
        $stmt_update->execute();
    } else {
        $stmt_insert = $conn->prepare("INSERT INTO conversations (sender_id, sender_name) VALUES (?, ?)");
        $stmt_insert->bind_param("ss", $sender_id, $sender_name);
        $stmt_insert->execute();
        $conversation_id = $stmt_insert->insert_id;
    }

    // *** ¡NUEVA LÓGICA! ***
    // Si hay un ID de conversación, intentamos extraer los detalles del mensaje
    if ($conversation_id && !empty($incoming_text)) {
        extract_customer_details($incoming_text, $conn, $conversation_id);
    }
    
    // El resto del código para guardar el mensaje...
    $message_text = $incoming_text;
    $message_type = 'text';
    $media_url = null;
    if (filter_var($incoming_text, FILTER_VALIDATE_URL) && strpos($incoming_text, 'lookaside.fbsbx.com') !== false) {
        $message_type = 'image';
        $media_url = $incoming_text;
        $message_text = '[Imagen]';
    }

    $stmt_msg = $conn->prepare("INSERT INTO messages (conversation_id, message_text, is_from_user, timestamp, message_type, media_url) VALUES (?, ?, 1, ?, ?, ?)");
    $stmt_msg->bind_param("issss", $conversation_id, $message_text, $timestamp, $message_type, $media_url);
    if ($stmt_msg->execute()) {
        http_response_code(200);
        echo json_encode(["status" => "success", "message" => "Message processed."]);
    } else {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Failed to save message."]);
    }
} else {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Invalid or incomplete data."]);
}
$conn->close();
?>