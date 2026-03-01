<?php
// Include the DB connection and auto-table generation config
require_once 'db.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

$action = $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'get_cars') {
        $result = $conn->query("SELECT * FROM cars ORDER BY id DESC");
        $cars = [];
        while($row = $result->fetch_assoc()) {
            $cars[] = [
                'plate' => $row['plate'],
                'name' => $row['name'],
                'model' => $row['model'],
                'owner' => $row['owner_name'],
                'phone' => $row['phone'],
                'date' => $row['entry_date'],
                'notes' => $row['notes'],
            ];
        }
        echo json_encode(["status" => "success", "data" => $cars]);
        exit;
    }

    if ($action === 'get_history') {
        $result = $conn->query("SELECT sh.* FROM service_history sh ORDER BY sh.id DESC");
        $history = [];
        while($row = $result->fetch_assoc()) {
            $history_id = $row['id'];
            $items_result = $conn->query("SELECT * FROM bill_items WHERE history_id = $history_id");
            $items = [];
            while($item = $items_result->fetch_assoc()) {
                $items[] = ['desc' => $item['description'], 'amount' => (float)$item['amount']];
            }
            $history[] = [
                'id' => $row['id'],
                'date' => date('n/j/Y', strtotime($row['service_date'])),
                'plate' => $row['car_plate'],
                'carName' => $row['car_name'],
                'owner' => $row['owner_name'],
                'items' => $items,
                'total' => (float)$row['total_amount']
            ];
        }
        echo json_encode(["status" => "success", "data" => $history]);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if ($action === 'add_car') {
        $plate = $input['plate'] ?? '';
        $name = $input['name'] ?? '';
        $model = $input['model'] ?? '';
        $owner = $input['owner'] ?? '';
        $phone = $input['phone'] ?? '';
        $date = !empty($input['date']) ? $input['date'] : date('Y-m-d');
        $notes = $input['notes'] ?? '';

        $stmt = $conn->prepare("INSERT INTO cars (plate, name, model, owner_name, phone, entry_date, notes) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssss", $plate, $name, $model, $owner, $phone, $date, $notes);
        if ($stmt->execute()) {
            echo json_encode(["status" => "success", "message" => "Car added"]);
        } else {
            echo json_encode(["status" => "error", "message" => $stmt->error]);
        }
        exit;
    }

    if ($action === 'update_car') {
        $new_plate = $input['plate'] ?? '';
        $original_plate = $input['original_plate'] ?? $new_plate;
        $stmt = $conn->prepare("UPDATE cars SET plate = ?, owner_name = ?, phone = ?, notes = ? WHERE plate = ?");
        $stmt->bind_param("sssss", $new_plate, $input['owner'], $input['phone'], $input['notes'], $original_plate);
        if ($stmt->execute()) {
             echo json_encode(["status" => "success", "message" => "Car updated"]);
        } else {
             echo json_encode(["status" => "error", "message" => $stmt->error]);
        }
        exit;
    }

    if ($action === 'delete_car') {
         $stmt = $conn->prepare("DELETE FROM cars WHERE plate = ?");
         $stmt->bind_param("s", $input['plate']);
         if ($stmt->execute()) {
             echo json_encode(["status" => "success", "message" => "Car deleted"]);
         } else {
             echo json_encode(["status" => "error", "message" => $stmt->error]);
         }
         exit;
    }

    if ($action === 'clear_history') {
        $conn->query("TRUNCATE TABLE bill_items");
        $conn->query("SET FOREIGN_KEY_CHECKS = 0");
        $conn->query("TRUNCATE TABLE service_history");
        $conn->query("SET FOREIGN_KEY_CHECKS = 1");
        echo json_encode(["status" => "success", "message" => "History cleared"]);
        exit;
    }

    if ($action === 'save_bill') {
        $plate = $input['plate'];
        $carName = $input['carName'] ?? '';
        $owner = $input['owner'] ?? '';
        $total = $input['total'];
        $items = $input['items']; // Array of {desc, amount}
        $date = date('Y-m-d'); // Current date for DB

        $conn->begin_transaction();

        try {
            // 1. Insert into history
            $stmt = $conn->prepare("INSERT INTO service_history (car_plate, car_name, owner_name, total_amount, service_date) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssds", $plate, $carName, $owner, $total, $date);
            $stmt->execute();
            $history_id = $conn->insert_id;

            // 2. Insert bill items
            $item_stmt = $conn->prepare("INSERT INTO bill_items (history_id, owner_name, car_plate, car_name, description, amount) VALUES (?, ?, ?, ?, ?, ?)");
            foreach($items as $item) {
                $item_stmt->bind_param("issssd", $history_id, $owner, $plate, $carName, $item['desc'], $item['amount']);
                $item_stmt->execute();
            }

            // 3. Delete from active cars garage
            $del_stmt = $conn->prepare("DELETE FROM cars WHERE plate = ?");
            $del_stmt->bind_param("s", $plate);
            $del_stmt->execute();

            $conn->commit();
            echo json_encode(["status" => "success", "message" => "Bill saved successfully"]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(["status" => "error", "message" => "Failed to save bill: " . $e->getMessage()]);
        }
        exit;
    }
}

echo json_encode(["status" => "error", "message" => "Invalid Action"]);
?>
