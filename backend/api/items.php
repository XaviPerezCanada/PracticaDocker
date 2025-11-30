<?php
// api/items.php

// Configurar cabeceras CORS para TODAS las solicitudes
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Responder a solicitudes OPTIONS para cumplir con CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Configurar Content-Type para las respuestas JSON
header("Content-Type: application/json");

require '../config.php';
require '../items.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        echo json_encode(getItems($pdo));
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Error al obtener items: ' . $e->getMessage()]);
    }
} elseif ($method === 'POST') {
    try {
        $data = json_decode(file_get_contents('php://input'), true);
        if (!empty($data['name']) && !empty($data['description'])) {
            $id = addItem($pdo, $data['name'], $data['description']);
            echo json_encode(['id' => $id, 'message' => 'Item added']);
        } else {
            http_response_code(400);
            echo json_encode(['error' => 'Name and description are required']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Error al agregar item: ' . $e->getMessage()]);
    }
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
}


