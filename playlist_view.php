<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'listener') {
    header("Location: index.php");
    exit();
}
include 'db.php';

$playlist_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch playlist info
$stmt = $conn->prepare("SELECT name FROM playlists WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $playlist_id, $_SESSION['user_id']);
$stmt->execute();
$stmt->bind_result($playlist_name);
$stmt->fetch();
$stmt->close();

if (!$playlist_name) {
    echo "<h2 style='color:red'>Playlist not found or access denied.</h2>";
    exit;
}

// Fetch songs in playlist
$songs = $conn->query("SELECT s.title, s.file_path, u.firstname, u.lastname FROM playlist_songs ps JOIN songs s ON ps.song_id = s.id JOIN users u ON s.artist_id = u.id WHERE ps.playlist_id = $playlist_id AND s.approved = 1");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($playlist_name) ?> - Playlist</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: #181818;
            color: #fff;
            font-family: 'Segoe UI', Arial, sans-serif;
        }
        .container {
            margin-top: 40px;
            max-width: 900px;
        }
        .playlist-header {
            background: linear-gradient(135deg, #232526 0%, #1a1a1a 100%);
            border-radius: 18px;
            padding: 28px 22px;
            margin-bottom: 32px;
            box-shadow: 0 8px 32px 0 rgba(0,0,0,0.18);
        }
        .playlist-header h2 {
            font-size: 2rem;
            font-weight: 700;
            color: #1db954;
            margin-bottom: 8px;
            letter-spacing: 1px;
        }
        .song-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .song-list li {
            background: rgba(30,30,30,0.92);
            border-radius: 14px;
            margin-bottom: 18px;
            padding: 18px 20px;
            display: flex;
            align-items: center;
            gap: 24px;
            box-shadow: 0 2px 8px rgba(30,185,84,0.08);
            transition: box-shadow 0.2s, background 0.2s;
        }
        .song-list li:hover {
            background: rgba(30,185,84,0.08);
            box-shadow: 0 8px 24px rgba(30,185,84,0.13);
        }
        .song-info {
            flex: 1 1 0;
            min-width: 0;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .song-title {
            font-size: 1.15rem;
            font-weight: 600;
            color: #fff;
            max-width: 420px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            display: block;
        }
        .song-artist {
            color: #1db954;
            font-size: 1rem;
            margin-top: 2px;
            max-width: 420px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            display: block;
            font-weight: 500;
        }
        audio {
            width: 400px;
            min-width: 120px;
            max-width: 400px;
            border-radius: 8px;
            background: #222;
            flex-shrink: 0;
        }
        .btn-secondary {
            border-radius: 20px;
            font-weight: 500;
            padding: 6px 18px;
            white-space: nowrap;
        }
        @media (max-width: 900px) {
            .container {
                max-width: 98vw;
            }
            audio {
                width: 100%;
                min-width: 0;
                max-width: 100%;
            }
            .song-title, .song-artist {
                max-width: 90vw;
            }
            .playlist-header {
                padding: 14px 8px;
            }
        }
        @media (max-width: 600px) {
            .song-list li {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
                padding: 14px 8px;
            }
            audio {
                margin-top: 8px;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="playlist-header">
        <h2><?= htmlspecialchars($playlist_name) ?> <span style="font-size:1rem;color:#aaa;">(Playlist)</span></h2>
        <a href="listener_dashboard.php" class="btn btn-secondary btn-sm mt-2">&larr; Back to Dashboard</a>
    </div>
    <h4 class="mb-3">Songs in this Playlist</h4>
    <ul class="song-list">
        <?php if ($songs->num_rows == 0): ?>
            <li>No songs in this playlist.</li>
        <?php else: while($song = $songs->fetch_assoc()): ?>
            <li>
                <span class="song-info">
                    <span class="song-title"><?= htmlspecialchars($song['title']) ?></span>
                    <span class="song-artist">by <?= htmlspecialchars($song['firstname'].' '.$song['lastname']) ?></span>
                </span>
                <audio controls>
                    <source src="<?= htmlspecialchars($song['file_path']) ?>" type="audio/mpeg">
                    Your browser does not support the audio element.
                </audio>
            </li>
        <?php endwhile; endif; ?>
    </ul>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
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
</script>
</body>
</html>