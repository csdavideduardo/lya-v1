<?php
require 'db_config.php';

// Habilitar reporte de errores para depuración (puedes quitar esto en producción)
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

header('Content-Type: application/json'); // Asegurarnos que la respuesta sea siempre JSON

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Recibimos todos los datos del formulario
    $product_id = $_POST['id'] ?? null;
    $sku = !empty($_POST['sku']) ? $_POST['sku'] : null;
    $name = $_POST['name'] ?? '';
    $description = $_POST['description'] ?? '';
    $price = $_POST['price'] ?? 0.00;
    $cost = !empty($_POST['cost']) ? $_POST['cost'] : 0.00;
    $category = $_POST['category'] ?? '';
    $stock = $_POST['stock'] ?? 0;
    $image_url = $_POST['image_url'] ?? null;

    if (empty($name) || !isset($_POST['price'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'El nombre y el precio son obligatorios.']);
        exit;
    }

    // Si recibimos un ID, es una ACTUALIZACIÓN (UPDATE)
    if ($product_id) {
        $sql = "UPDATE products SET sku=?, name=?, description=?, price=?, cost=?, category=?, stock=?, image_url=? WHERE id=?";
        $stmt = $conn->prepare($sql);
        
        // --- LÍNEA CORREGIDA ---
        // La cadena de tipos ahora es "sssddsisi" que corresponde a los 9 parámetros.
        $stmt->bind_param("sssddsisi", $sku, $name, $description, $price, $cost, $category, $stock, $image_url, $product_id);
    } 
    // Si NO recibimos un ID, es una CREACIÓN (INSERT)
    else {
        $sql = "INSERT INTO products (sku, name, description, price, cost, category, stock, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        // Esta línea ya era correcta
        $stmt->bind_param("sssddsis", $sku, $name, $description, $price, $cost, $category, $stock, $image_url);
    }

    if ($stmt->execute()) {
        $message = $product_id ? 'Producto actualizado correctamente.' : 'Producto añadido correctamente.';
        echo json_encode(['status' => 'success', 'message' => $message]);
    } else {
        http_response_code(500);
        if ($conn->errno == 1062) {
             echo json_encode(['status' => 'error', 'message' => 'Error: El SKU ingresado ya existe.']);
        } else {
             // Devolvemos el error específico de la base de datos para facilitar la depuración
             echo json_encode(['status' => 'error', 'message' => 'Error al guardar el producto: ' . $stmt->error]);
        }
    }
    $stmt->close();

} else {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido.']);
}

$conn->close();
?>