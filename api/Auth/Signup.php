<?php

session_start();

header("Access-Control-Allow-Origin: http://localhost:5173");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");



if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require "../../connection/connection.php";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $data = json_decode(file_get_contents("php://input"), true);

    $name = $data['name'] ?? null;
    $email = $data['email'] ?? null;
    $password = $data['password'] ?? null;

    if (!$name || !$email || !$password) {
        echo json_encode([
            "status" => "error",
            "message" => "Missing required fields."
        ]);
        exit();
    }


    $hashed_password = password_hash($password, PASSWORD_DEFAULT);


    $query1 = "SELECT id FROM users WHERE email = '$email'";
    $res1 = mysqli_query($conc, $query1);

    if (mysqli_num_rows($res1) > 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Email already registered."
        ]);
        exit();
    }


    $query2 = "
        INSERT INTO users (name, email, password)
        VALUES ('$name', '$email', '$hashed_password')
    ";

    $_SESSION["email"] = $email;
    $_SESSION["name"] = $name;



    if (mysqli_query($conc, $query2)) {
        echo json_encode([
            "status" => "success",
            "message" => "Account created successfully!",
            "user" => [
                "name" => $name,
                "email" => $email,
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Database error."
        ]);
    }
}
