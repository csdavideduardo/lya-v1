<?php
require 'db_config.php';
date_default_timezone_set('America/Guatemala');

$input = json_decode(file_get_contents('php://input'), true);
$sender_id = $input['sender_id'] ?? null;

if (!$sender_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Falta el ID del remitente.']);
    exit;
}

$conn->begin_transaction();

try {
    // 1. Obtener datos de la conversación
    $stmt_conv = $conn->prepare("SELECT id, customer_name, customer_phone, customer_email, customer_address, payment_method FROM conversations WHERE sender_id = ?");
    $stmt_conv->bind_param("s", $sender_id);
    $stmt_conv->execute();
    $conversation = $stmt_conv->get_result()->fetch_assoc();
    $stmt_conv->close();
    if (!$conversation) throw new Exception('Conversación no encontrada.');
    
    $conversation_id = $conversation['id'];
    $customer_email = $conversation['customer_email'];
    $customer_name = $conversation['customer_name'];

    // 2. Obtener productos del carrito
    $sql_cart = "SELECT p.id, p.name, cp.price_at_sale, COUNT(cp.product_id) as quantity FROM chat_products cp JOIN products p ON cp.product_id = p.id WHERE cp.conversation_id = ? GROUP BY p.id, p.name, cp.price_at_sale";
    $stmt_cart = $conn->prepare($sql_cart);
    $stmt_cart->bind_param("i", $conversation_id);
    $stmt_cart->execute();
    $cart_items = $stmt_cart->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_cart->close();
    if (empty($cart_items)) throw new Exception('El carrito está vacío.');

    // 3. Lógica de Cliente: Buscar o Crear
    $client_id = null;
    if (!empty($customer_email)) {
        // Buscar cliente por email
        $stmt_client = $conn->prepare("SELECT id FROM clients WHERE email = ?");
        $stmt_client->bind_param("s", $customer_email);
        $stmt_client->execute();
        $client_result = $stmt_client->get_result();
        
        if ($client_result->num_rows > 0) {
            // Cliente encontrado
            $client = $client_result->fetch_assoc();
            $client_id = $client['id'];
        } else {
            // Cliente no encontrado, lo creamos
            $sql_new_client = "INSERT INTO clients (name, email, phone, address) VALUES (?, ?, ?, ?)";
            $stmt_new_client = $conn->prepare($sql_new_client);
            $stmt_new_client->bind_param("ssss", $customer_name, $customer_email, $conversation['customer_phone'], $conversation['customer_address']);
            $stmt_new_client->execute();
            $client_id = $stmt_new_client->insert_id;
            $stmt_new_client->close();
        }
        $stmt_client->close();
    }
    
    // 4. Calcular total y generar número de orden
    $total_amount = array_reduce($cart_items, fn($sum, $item) => $sum + ($item['price_at_sale'] * $item['quantity']), 0);
    $order_number = date('Y-md') . '-' . $conversation_id . '-' . time();

    // 5. Crear la orden en la tabla `orders`, AHORA CON client_id
    $sql_order = "INSERT INTO orders (conversation_id, client_id, order_number, total_amount, customer_name, customer_phone, customer_email, customer_address, payment_method) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt_order = $conn->prepare($sql_order);
    $stmt_order->bind_param("iisdsssss", $conversation_id, $client_id, $order_number, $total_amount, $customer_name, $conversation['customer_phone'], $customer_email, $conversation['customer_address'], $conversation['payment_method']);
    if (!$stmt_order->execute()) throw new Exception('Error al guardar la orden.');
    $order_id = $stmt_order->insert_id;
    $stmt_order->close();

    // 6. Mover productos a `order_items`
    $sql_items = "INSERT INTO order_items (order_id, product_id, quantity, price_at_sale, product_name) VALUES (?, ?, ?, ?, ?)";
    $stmt_items = $conn->prepare($sql_items);
    foreach ($cart_items as $item) {
        $stmt_items->bind_param("iiids", $order_id, $item['id'], $item['quantity'], $item['price_at_sale'], $item['name']);
        $stmt_items->execute();
    }
    $stmt_items->close();

    // 7. Vaciar el carrito
    $stmt_clear = $conn->prepare("DELETE FROM chat_products WHERE conversation_id = ?");
    $stmt_clear->bind_param("i", $conversation_id);
    $stmt_clear->execute();
    $stmt_clear->close();

    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Orden creada exitosamente.', 'order_number' => $order_number]);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>