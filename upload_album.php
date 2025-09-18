<?php
session_start();
include 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['album_name']) && isset($_FILES['album_songs'])) {
    $album_name = trim($_POST['album_name']);
    $artist_id = $_SESSION['user_id'];

    // Create album
    $stmt = $conn->prepare("INSERT INTO albums (artist_id, name) VALUES (?, ?)");
    $stmt->bind_param("is", $artist_id, $album_name);
    $stmt->execute();
    $album_id = $stmt->insert_id;
    $stmt->close();

    // Upload each song
    foreach ($_FILES['album_songs']['name'] as $key => $name) {
        $tmp_name = $_FILES['album_songs']['tmp_name'][$key];
        if ($tmp_name == '') continue; // skip empty
        $filename = uniqid() . '_' . basename($name);
        $target = 'uploads/' . $filename;
        if (move_uploaded_file($tmp_name, $target)) {
            $title = pathinfo($name, PATHINFO_FILENAME);
            $stmt = $conn->prepare("INSERT INTO songs (artist_id, title, file_path, album_id, approved) VALUES (?, ?, ?, ?, 0)");
            $stmt->bind_param("issi", $artist_id, $title, $target, $album_id);
            $stmt->execute();
            $stmt->close();
        }
    }
    header("Location: artist_dashboard.php");
    exit();
}
?>