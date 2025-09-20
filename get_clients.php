<?php
require 'db_config.php';

$sql = "SELECT id, name, email, phone FROM clients ORDER BY name ASC";
$result = $conn->query($sql);
$clients = [];

if ($result) {
    while($row = $result->fetch_assoc()) {
        $clients[] = $row;
    }
}

echo json_encode($clients);
$conn->close();
?>