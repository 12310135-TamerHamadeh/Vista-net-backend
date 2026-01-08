<?php
header("Access-Control-Allow-Origin: http://localhost:5173");
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

require "../../connection/connection.php";

if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $data = json_decode(file_get_contents("php://input"), true);

    $email = $data['email'] ?? null;
    $password = $data['password'] ?? null;

    if (!$email || !$password) {
        echo json_encode([
            "status" => "error",
            "message" => "Missing fields: email or password"
        ]);
        exit();
    }

    $query = "SELECT * FROM users WHERE email = '$email'";
    $res = mysqli_query($conc, $query);

    if (mysqli_num_rows($res) != 1) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid email or password"
        ]);
        exit();
    }

    $user = mysqli_fetch_assoc($res);

    if (!password_verify($password, $user['password'])) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid email or password"
        ]);
        exit();
    }

    session_start();
    $_SESSION["id"] = $user['id'];
    $_SESSION["email"] = $user['email'];
    $_SESSION["name"] = $user['name'];  

    echo json_encode([
        "status" => "success",
        "message" => "Login successful",
        "user" => [
            "id" => $user['id'],
            "name" => $user['name'],
            "email" => $user['email'],
            "role" => $user['Role']
        ]
    ]);
}
