<?php

include 'db.php';
session_start();

header('Content-Type: application/json');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $role = $_POST['role'];
    $email = $_POST['email'];
    $password = $_POST['password'];

    // Admin login
    $admin_username = 'admin@soundnext.com';
    $admin_password = 'Admin@123';

    if ($role === 'admin') {
        if ($email !== $admin_username) {
            echo json_encode([
                'success' => false,
                'message' => 'Email is not valid.'
            ]);
            exit();
        }
        if ($password !== $admin_password) {
            echo json_encode([
                'success' => false,
                'message' => 'Password is invalid.'
            ]);
            exit();
        }
        $_SESSION['user_id'] = 0;
        $_SESSION['firstname'] = 'Admin';
        $_SESSION['lastname'] = '';
        $_SESSION['role'] = 'admin';
        echo json_encode([
            'success' => true,
            'redirect' => 'admin_dasboard.php'
        ]);
        exit();
    } else {
        // Check if email exists for the selected role
        $stmt = $conn->prepare("SELECT id, password, firstname, lastname, role FROM users WHERE email = ? AND role = ?");
        $stmt->bind_param("ss", $email, $role);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows == 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Email is not valid.'
            ]);
            exit();
        }

        $stmt->bind_result($id, $hashed_password, $firstname, $lastname, $db_role);
        $stmt->fetch();

        // Now check password
        if (!password_verify($password, $hashed_password)) {
            echo json_encode([
                'success' => false,
                'message' => 'Password is invalid.'
            ]);
            exit();
        }

        // Success
        $_SESSION['user_id'] = $id;
        $_SESSION['firstname'] = $firstname;
        $_SESSION['lastname'] = $lastname;
        $_SESSION['role'] = $db_role;
        if ($db_role === 'artist') {
            $redirect = 'artist_dashboard.php';
        } elseif ($db_role === 'listener') {
            $redirect = 'listener_dashboard.php';
        } else {
            $redirect = 'index.php';
        }
        echo json_encode([
            'success' => true,
            'redirect' => $redirect
        ]);
        exit();
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request.'
    ]);
    exit();
}
?>