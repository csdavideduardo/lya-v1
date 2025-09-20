<?php
require 'db_config.php';

// --- SQL MODIFICADO ---
// Ahora también seleccionamos la columna units_sold
$sql = "SELECT id, sku, name, category, price, stock, image_url, units_sold FROM products ORDER BY created_at DESC";
$result = $conn->query($sql);
$products = [];

if ($result) {
    while($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}

echo json_encode($products);

$conn->close();
?>