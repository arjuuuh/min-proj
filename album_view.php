<?php
session_start();
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['artist', 'listener'])) {
    header("Location: index.php");
    exit();
}
include 'db.php';

if (!isset($_GET['id'])) {
    header("Location: artist_dashboard.php");
    exit();
}
$album_id = intval($_GET['id']);

// Fetch album info (remove artist_id check)
$album_stmt = $conn->prepare("SELECT * FROM albums WHERE id = ?");
$album_stmt->bind_param("i", $album_id);
$album_stmt->execute();
$album_result = $album_stmt->get_result();
$album = $album_result->fetch_assoc();
$album_stmt->close();

if (!$album) {
    echo "<div style='color:#fff;padding:40px;font-size:1.3rem;'>Album not found or access denied.</div>";
    exit();
}

// Fetch songs in album
$songs_stmt = $conn->prepare("SELECT title, file_path, approved FROM songs WHERE album_id = ?");
$songs_stmt->bind_param("i", $album_id);
$songs_stmt->execute();
$songs_result = $songs_stmt->get_result();
$songs_in_album = [];
while ($row = $songs_result->fetch_assoc()) {
    $songs_in_album[] = $row;
}
$songs_stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($album['name']) ?> - Album Songs</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body {
            background: #181818;
            min-height: 100vh;
            font-family: 'Segoe UI', Arial, sans-serif;
            color: #fff;
        }
        .navbar {
            background: rgb(0, 0, 0);
        }
        .navbar-brand {
            color: #fff !important;
            font-weight: 700;
            font-size: 1.5rem;
            letter-spacing: 2px;
        }
        .album-section {
            background: rgba(0,0,0,0.40);
            border-radius: 18px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.12);
            padding: 32px 24px;
            margin-top: 32px;
            max-width: 700px;
            margin-left: auto;
            margin-right: auto;
        }
        .album-header {
            color: #fff;
            font-size: 1.7rem;
            font-weight: 700;
            margin-bottom: 18px;
            letter-spacing: 1px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .album-song-list {
            list-style: none;
            padding-left: 0;
            margin-top: 10px;
        }
        .album-song {
            display: flex;
            align-items: center;
            gap: 18px;
            background: rgba(20, 40, 40, 0.18);
            border-radius: 10px;
            margin-bottom: 10px;
            padding: 10px 16px;
            font-size: 0.98rem;
            font-weight: 500;
            color: #1db954;
            box-shadow: 0 1px 6px rgba(0,0,0,0.10);
            transition: background 0.2s, box-shadow 0.2s;
            flex-wrap: wrap; /* Allow wrapping for long text */
        }
        .album-song span {
            flex: 1 1 0;
            min-width: 0;
            max-width: 100%;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            display: inline-block;
            vertical-align: middle;
            font-size: 1.08rem;
            color: #1db954;
        }
        .album-song audio {
            width: 480px;
            min-width: 180px;
            max-width: 100%;
            margin-left: 8px;
            border-radius: 8px;
            background: #232323;
            outline: 2px solid #1db95433;
            transition: outline 0.2s;
        }
        .album-song audio:focus {
            outline: 2px solid #1db954;
        }
        .album-song .badge {
            margin-left: 8px;
            font-size: 0.95rem;
            font-weight: 600;
        }
        .back-link {
            color: #fff;
            text-decoration: underline;
            font-size: 1.1rem;
            margin-bottom: 18px;
            display: inline-block;
        }
        @media (max-width: 768px) {
            .album-section {
                padding: 14px 4px;
            }
            .album-header {
                font-size: 1.2rem;
            }
            .album-song {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
            .album-song span {
                max-width: 90vw;
                white-space: normal;
                overflow: visible;
                text-overflow: unset;
            }
            .album-song audio {
                width: 100%;
                min-width: 0;
                max-width: 100%;
                margin-left: 0;
                margin-top: 8px;
            }
        }
        @media (max-width: 700px) {
            .album-song {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
            .album-song audio {
                width: 100%;
                min-width: 0;
                max-width: 100%;
                margin-left: 0;
                margin-top: 8px;
            }
            .album-song span {
                max-width: 100vw;
                white-space: normal;
                overflow: visible;
                text-overflow: unset;
            }
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg mb-2">
    <div class="container">
        <a class="navbar-brand" href="#">SoundNext</a>
        <div class="ms-auto">
            <a href="artist_dashboard.php" class="btn btn-danger px-4">Dashboard</a>
        </div>
    </div>
</nav>
<div class="container">
    <div class="album-section">
        <a href="artist_dashboard.php" class="back-link"><i class="bi bi-arrow-left"></i> Back to Dashboard</a>
        <div class="album-header"><i class="bi bi-disc"></i> <?= htmlspecialchars($album['name']) ?></div>
        <ul class="album-song-list">
            <?php foreach ($songs_in_album as $song): ?>
                <li class="album-song">
                    <span><?= htmlspecialchars($song['title']) ?></span>
                    <?php if ($song['approved']): ?>
                        <audio controls>
                            <source src="<?= htmlspecialchars($song['file_path']) ?>" type="audio/mpeg">
                        </audio>
                    <?php else: ?>
                        <span class="badge bg-warning text-dark">Pending</span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Find all audio elements in the main song list
    function setupAutoplayNext(selector) {
        var lists = document.querySelectorAll(selector);
        lists.forEach(function(list) {
            var audios = list.querySelectorAll('audio');
            audios.forEach(function(audio, idx) {
                audio.addEventListener('ended', function() {
                    var next = audios[idx + 1];
                    if (next) {
                        next.play();
                        next.scrollIntoView({behavior: "smooth", block: "center"});
                    }
                });
            });
        });
    }
    // For your song lists
    setupAutoplayNext('.song-list');
    setupAutoplayNext('.album-song-list');
});
document.addEventListener('play', function(e){
    if(e.target.tagName === 'AUDIO'){
        let audios = document.querySelectorAll('audio');
        audios.forEach(function(audio){
            if(audio !== e.target){
                audio.pause();
                audio.currentTime = 0;
            }
        });
    }
}, true);
</script>
</body>
</html>