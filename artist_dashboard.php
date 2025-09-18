<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'artist') {
    header("Location: index.php");
    exit();
}
include 'db.php';

// Handle playlist creation
$playlist_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_playlist'])) {
    $playlist_name = trim($_POST['playlist_name']);
    $user_id = $_SESSION['user_id'];
    if ($playlist_name !== '') {
        $stmt = $conn->prepare("INSERT INTO playlists (user_id, name) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $playlist_name);
        if ($stmt->execute()) {
            $playlist_message = '<div class="alert alert-success">Playlist created!</div>';
        } else {
            $playlist_message = '<div class="alert alert-danger">Could not create playlist.</div>';
        }
        $stmt->close();
    }
}

// Handle playlist deletion
if (isset($_POST['delete_playlist']) && isset($_POST['playlist_id'])) {
    $playlist_id = intval($_POST['playlist_id']);
    $del = $conn->prepare("DELETE FROM playlists WHERE id = ? AND user_id = ?");
    $del->bind_param("ii", $playlist_id, $_SESSION['user_id']);
    $del->execute();
    $del->close();
    $del_songs = $conn->prepare("DELETE FROM playlist_songs WHERE playlist_id = ?");
    $del_songs->bind_param("i", $playlist_id);
    $del_songs->execute();
    $del_songs->close();
    header("Location: artist_dashboard.php");
    exit();
}

// Handle adding song to playlist
$song_add_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_playlist'])) {
    $playlist_id = intval($_POST['playlist_id']);
    $song_id = intval($_POST['song_id']);
    $check = $conn->prepare("SELECT playlist_id FROM playlist_songs WHERE playlist_id = ? AND song_id = ?");
    $check->bind_param("ii", $playlist_id, $song_id);
    $check->execute();
    $check->store_result();
    if ($check->num_rows == 0) {
        $stmt = $conn->prepare("INSERT INTO playlist_songs (playlist_id, song_id) VALUES (?, ?)");
        $stmt->bind_param("ii", $playlist_id, $song_id);
        if ($stmt->execute()) {
            $song_add_message = '<div class="alert alert-success">Song added to playlist!</div>';
        } else {
            $song_add_message = '<div class="alert alert-danger">Could not add song to playlist.</div>';
        }
        $stmt->close();
    } else {
        $song_add_message = '<div class="alert alert-warning">Song already in playlist.</div>';
    }
    $check->close();
}

// Handle album deletion
if (isset($_POST['delete_album_id'])) {
    $album_id = intval($_POST['delete_album_id']);
    // Delete songs in album
    $del_songs = $conn->prepare("DELETE FROM songs WHERE album_id = ?");
    $del_songs->bind_param("i", $album_id);
    $del_songs->execute();
    $del_songs->close();
    // Delete album
    $del_album = $conn->prepare("DELETE FROM albums WHERE id = ? AND artist_id = ?");
    $del_album->bind_param("ii", $album_id, $_SESSION['user_id']);
    $del_album->execute();
    $del_album->close();
    header("Location: artist_dashboard.php");
    exit();
}

// Handle rating submission
$rating_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rate_song'])) {
    $song_id = intval($_POST['song_id']);
    $rating = isset($_POST['rating']) ? intval($_POST['rating']) : 0;
    $user_id = $_SESSION['user_id'];
    if ($rating >= 1 && $rating <= 5) {
        $stmt = $conn->prepare("INSERT INTO ratings (user_id, song_id, rating) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE rating = VALUES(rating)");
        $stmt->bind_param("iii", $user_id, $song_id, $rating);
        if ($stmt->execute()) {
            $rating_message = '<div class="alert alert-success">Your rating has been saved!</div>';
        } else {
            $rating_message = '<div class="alert alert-danger">Could not save rating.</div>';
        }
        $stmt->close();
    }
}

// Handle rating removal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_rating'])) {
    $song_id = intval($_POST['song_id']);
    $user_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("DELETE FROM ratings WHERE user_id = ? AND song_id = ?");
    $stmt->bind_param("ii", $user_id, $song_id);
    if ($stmt->execute()) {
        $rating_message = '<div class="alert alert-success">Your rating has been removed!</div>';
    } else {
        $rating_message = '<div class="alert alert-danger">Could not remove rating.</div>';
    }
    $stmt->close();
}

// Fetch approved songs
$songs = $conn->query("SELECT s.id, s.title, s.file_path, u.firstname, u.lastname FROM songs s JOIN users u ON s.artist_id = u.id WHERE s.approved = 1");

// Fetch this artist's pending uploads
$pending = $conn->prepare("SELECT id, title FROM songs WHERE artist_id = ? AND approved = 0");
$pending->bind_param("i", $_SESSION['user_id']);
$pending->execute();
$pending_result = $pending->get_result();

// Fetch artist playlists into array
$playlists = $conn->prepare("SELECT id, name FROM playlists WHERE user_id = ?");
$playlists->bind_param("i", $_SESSION['user_id']);
$playlists->execute();
$playlists_result = $playlists->get_result();
$playlists_arr = [];
while($pl = $playlists_result->fetch_assoc()) {
    $playlists_arr[] = $pl;
}
$playlists->close();

// Fetch albums and their songs
$albums = $conn->prepare("SELECT * FROM albums WHERE artist_id = ? ORDER BY created_at DESC");
$albums->bind_param("i", $_SESSION['user_id']);
$albums->execute();
$albums_result = $albums->get_result();

$albums_with_songs = [];
while ($album = $albums_result->fetch_assoc()) {
    $album_id = $album['id'];
    $songs_in_album = [];
    $res = $conn->prepare("SELECT title, file_path, approved FROM songs WHERE album_id = ?");
    $res->bind_param("i", $album_id);
    $res->execute();
    $songs_result = $res->get_result();
    while ($row = $songs_result->fetch_assoc()) {
        $songs_in_album[] = $row;
    }
    $albums_with_songs[] = [
        'id' => $album_id,
        'name' => $album['name'],
        'songs' => $songs_in_album
    ];
    $res->close();
}

// Fetch user ratings
$user_ratings = [];
$res = $conn->prepare("SELECT song_id, rating FROM ratings WHERE user_id = ?");
$res->bind_param("i", $_SESSION['user_id']);
$res->execute();
$result = $res->get_result();
while ($row = $result->fetch_assoc()) {
    $user_ratings[$row['song_id']] = $row['rating'];
}
$res->close();

// Fetch average ratings for all songs
$avg_ratings = [];
$res = $conn->query("SELECT song_id, AVG(rating) as avg_rating FROM ratings GROUP BY song_id");
while ($row = $res->fetch_assoc()) {
    $avg_ratings[$row['song_id']] = round($row['avg_rating'], 1);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Artist Dashboard - SoundNext</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Bootstrap CSS & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body {
            background: transparent !important;
            min-height: 100vh;
            background-size: cover;
            font-family: 'Segoe UI', Arial, sans-serif;
            color: #fff;
        }
        .navbar {
            background: rgb(0, 0, 0);
        }
        .navbar-brand, .nav-link {
            color: #fff !important;
            font-weight: 700;
            font-size: 1.5rem;
            letter-spacing: 2px;
        }
        .dashboard-section {
            border-radius: 20px;
            box-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.18);
            padding: 32px 24px;
            margin-top: 32px;
        }
        .feature-box {
            border-radius: 14px;
            padding: 24px 18px;
            margin-bottom: 32px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            min-height: 220px;
            transition: transform 0.25s, box-shadow 0.25s, background 0.25s;
            background: rgba(0, 0, 0, 0);
        }
        .feature-box:hover {
            transform: translateY(-8px) scale(1.03);
            box-shadow: 0 12px 36px rgba(31,38,135,0.18);
            background: rgba(0,0,0,0.98);
        }
        .feature-box h4 {
            color: #fff;
            font-weight: 700;
            margin-bottom: 18px;
        }
        .btn-primary, .btn-outline-primary, .btn-spotify {
            border-radius: 24px;
            font-weight: 600;
            padding: 8px 28px;
            box-shadow: 0 2px 8px rgba(13,110,253,0.08);
            transition: background 0.2s, color 0.2s;
            background: #2857bdff;
            color: #fff;
            border: none;
        }
        .btn-danger {
            background: #000;
            border: none;
        }
        .btn-danger:hover {
            background: #2857bdff;
            color: #fff;
        }
        .form-control {
            border-radius: 8px;
            border: 1.5px solid #222;
            box-shadow: 0 1px 4px rgba(0, 128, 255, 0.9);
            padding: 10px 16px;
            background: #222;
            color: #fff;
        }
        .form-control:focus {
            background: #222;
            color: #fff;
            border-color: #2857bdff;
            box-shadow: 0 0 0 0.2rem rgba(29,185,84,0.15);
        }
        .alert-success {
            background: rgba(0, 0, 0, 0);
            color: #fff;
            font-size: 1.15rem;
            font-weight: 500;
            border-radius: 0 0 18px 18px;
            border: none;
            margin-bottom: 0;
            margin-top: 24px;
            letter-spacing: 1px;
        }
        ul.list-unstyled li {
            margin-bottom: 10px;
            font-size: 1.08rem;
            color: #fff;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .bi {
            color: #0d6efd;
            font-size: 1.3rem;
        }
        .song-list {
            list-style: none;
            padding: 0;
        }
        .song-list li {
            background: rgba(30,30,30,0.85);
            border-radius: 14px;
            margin-bottom: 18px;
            padding: 18px 20px;
            display: flex;
            align-items: center;
            gap: 18px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            transition: background 0.2s;
        }
        .song-list li:hover {
            background: rgba(0, 0, 0, 0.13);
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
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 100%;
            display: block;
        }
        .song-artist {
            color: #1db954;
            font-size: 1rem;
            margin-left: 0;
            margin-top: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 100%;
            display: block;
        }
        .song-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 260px;
        }
        audio {
            width: 300px;
        }
        audio::-webkit-media-controls-play-button {
            background-color: #1db954;
            border-radius: 50%;
            transition: background 0.2s;
        }
        .pending-section {
            background: rgba(0,0,0,0.42);
            border-radius: 14px;
            padding: 18px 18px;
            margin-bottom: 24px;
            box-shadow: 0 2px 8px rgba(30,185,84,0.08);
        }
        .pending-section h5 {
            color: #ffc107;
            font-weight: 600;
        }
        .badge.bg-warning {
            background: #ffc107;
            color: #222;
        }
        .playlist-section {
            background: rgba(0, 0, 0, 0);
            border-radius: 14px;
            padding: 24px 18px;
            margin-bottom: 32px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }
        .playlist-list {
            margin-top: 18px;
        }
        .playlist-list li {
            color: #fff;
            background: rgba(0, 0, 0, 1);
            border-radius: 10px;
            padding: 8px 14px;
            margin-bottom: 8px;
            font-weight: 500;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .all-songs-section {
            background: rgba(0,0,0,0.40);
            border-radius: 18px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.12);
            padding: 32px 24px;
            margin-top: 32px;
        }
        .all-songs-header {
            color: #fff;
            font-size: 1.4rem;
            font-weight: 700;
            margin-bottom: 18px;
            letter-spacing: 1px;
        }
        .album-section {
            background: rgba(0,0,0,0.40);
            border-radius: 18px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.12);
            padding: 32px 24px;
            margin-top: 32px;
        }
        .album-header {
            color: #fff;
            font-size: 1.4rem;
            font-weight: 700;
            margin-bottom: 18px;
            letter-spacing: 1px;
        }
        .album-list {
            list-style: none;
            padding: 0;
        }
        .album-list li {
            background: rgba(30,30,30,0.85);
            border-radius: 14px;
            margin-bottom: 18px;
            padding: 18px 20px;
        }
        .album-title {
            font-size: 1.15rem;
            font-weight: 600;
            color: #fff;
        }
        /* --- Improved Album Song Styles --- */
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
            font-size: 1.08rem;
            font-weight: 500;
            color: #1db954;
            box-shadow: 0 1px 6px rgba(0,0,0,0.10);
            transition: background 0.2s, box-shadow 0.2s;
        }
        .album-song:hover {
            background: rgba(30, 185, 84, 0.08);
            box-shadow: 0 4px 16px rgba(30,185,84,0.13);
            color: #fff;
        }
        .album-song audio {
            width: 180px;
            min-width: 100px;
            max-width: 220px;
            margin-left: 8px;
        }
        .album-song .badge {
            margin-left: 8px;
            font-size: 0.95rem;
            font-weight: 600;
        }
        /* Album dashboard row styling */
        .album-dashboard-row .album-section,
        .album-dashboard-row .feature-box {
            min-height: 320px;
        }
        @media (max-width: 991px) {
            .dashboard-section .row > div {
                margin-bottom: 24px;
            }
            .all-songs-section, .album-section {
                padding: 18px 6px;
            }
        }
        @media (max-width: 768px) {
            .dashboard-section {
                padding: 18px 6px;
            }
            .feature-box {
                min-height: 160px;
                padding: 18px 8px;
            }
            .album-dashboard-row .album-section,
            .album-dashboard-row .feature-box {
                min-height: unset;
                margin-bottom: 18px;
            }
            .album-list li {
                padding: 14px 8px;
            }
            .album-title {
                font-size: 1.08rem;
            }
            .album-song audio {
                width: 100%;
                margin-left: 0;
                margin-top: 8px;
            }
        }
        #bgvid {
            position: fixed;
            right: 0;
            bottom: 0;
            min-width: 100vw;
            min-height: 100vh;
            width: auto;
            height: auto;
            z-index: -1;
            object-fit: cover;
        }
    </style>
</head>
<body>
    <video autoplay muted loop id="bgvid">
        <source src="stringing.mp4" type="video/mp4">
        Your browser does not support the video tag.
    </video>

<nav class="navbar navbar-expand-lg mb-2">
    <div class="container">
        <a class="navbar-brand" href="#">
            <img src="logo.png" alt="Logo" style="height:60px;width:60px;object-fit:cover;border-radius:50%;border:3px solid #fff;box-shadow:0 2px 8px rgba(0,0,0,0.12);background:#fff;">
            SoundNext
        </a>
        <div class="ms-auto">
            <a href="logout.php" class="btn btn-spotify px-4">Logout</a>
        </div>
    </div>
</nav>

<div class="container">
    <!-- Personalized Welcome -->
    <div class="alert alert-success text-center">
        Welcome, <?php echo htmlspecialchars($_SESSION['firstname']); ?> (Artist)!
    </div>
    <div class="dashboard-section">
        <div class="row">
            <!-- Playlist Section -->
            <div class="col-md-6 col-lg-5 playlist-section">
                <h4><i class="bi bi-list-ul"></i> Your Playlists</h4>
                <?php if ($playlist_message) echo $playlist_message; ?>
                <form method="POST" class="mb-3">
                    <div class="input-group">
                        <input type="text" name="playlist_name" class="form-control" placeholder="New Playlist Name" required>
                        <button type="submit" name="create_playlist" class="btn btn-spotify">Create</button>
                    </div>
                </form>
                <ul class="playlist-list">
                    <?php foreach($playlists_arr as $pl): ?>
                        <li>
                            <span>
                                <i class="bi bi-music-note-list"></i>
                                <a href="artist_playlist_view.php?id=<?= $pl['id'] ?>" style="color:#fff;text-decoration:underline;">
                                    <?= htmlspecialchars($pl['name']) ?>
                                </a>
                            </span>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this playlist?');">
                                <input type="hidden" name="playlist_id" value="<?= $pl['id'] ?>">
                                <button type="submit" name="delete_playlist" class="btn btn-sm btn-danger ms-2">
                                    <i class="bi bi-trash"></i> Delete
                                </button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <!-- Music Upload (Artist Only) -->
            <div class="col-md-6 col-lg-7 mb-4">
                <div class="feature-box h-100">
                    <h4><i class="bi bi-cloud-arrow-up"></i> Upload Your Music</h4>
                    <form action="upload_music.php" method="POST" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label for="song_title" class="form-label">Song Title</label>
                            <input type="text" class="form-control" name="song_title" required>
                        </div>
                        <div class="mb-3">
                            <label for="music_file" class="form-label">Music File (mp3)</label>
                            <input type="file" class="form-control" name="music_file" accept=".mp3" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Upload</button>
                    </form>
                    <!-- Pending uploads -->
                    <?php if ($pending_result->num_rows > 0): ?>
                        <div class="pending-section mt-4">
                            <h5><i class="bi bi-hourglass-split"></i> Pending Approval</h5>
                            <ul class="mb-0">
                                <?php while($p = $pending_result->fetch_assoc()): ?>
                                    <li><?= htmlspecialchars($p['title']) ?> <span class="badge bg-warning text-dark">Pending</span></li>
                                <?php endwhile; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <!-- Album Dashboard Row: Your Albums & Upload Album side by side -->
       
          <div class="row album-dashboard-row mb-4">
            <!-- Your Albums (left column) -->
            <div class="col-md-6">
                <div class="album-section">
                    <div class="album-header"><i class="bi bi-collection"></i> Your Albums</div>
                    <ul class="album-list">
                        <?php foreach ($albums_with_songs as $album): ?>
                            <li>
                                <div class="d-flex justify-content-between align-items-center">
                                    <div class="album-title">
                                        <a href="album_view.php?id=<?= $album['id'] ?>" style="color:#fff;text-decoration:underline;">
                                            <?= htmlspecialchars($album['name']) ?>
                                        </a>
                                    </div>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this album and all its songs?');">
                                        <input type="hidden" name="delete_album_id" value="<?= $album['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger ms-2">
                                            <i class="bi bi-trash"></i> Delete
                                        </button>
                                    </form>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            <!-- Upload Album (right column) -->
            <div class="col-md-6">
                <div class="feature-box">
                    <div class="album-header"><i class="bi bi-disc"></i> Upload Album (Multiple Songs)</div>
                    <form action="upload_album.php" method="POST" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label for="album_name" class="form-label">Album Name</label>
                            <input type="text" class="form-control" name="album_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="album_songs" class="form-label">Songs (mp3, multiple)</label>
                            <input type="file" class="form-control" name="album_songs[]" accept=".mp3" multiple required>
                        </div>
                        <button type="submit" class="btn btn-primary">Upload Album</button>
                    </form>
                </div>
            </div>
        </div>
        <!-- All Songs Section -->
        <div class="all-songs-section mt-4">
            <?php if ($song_add_message) echo $song_add_message; ?>
            <div class="all-songs-header"><i class="bi bi-headphones"></i> All Songs</div>
            <form class="d-flex mb-3" onsubmit="return false;">
                <input class="form-control me-2" type="search" id="mainSongSearch" placeholder="Search for songs, artists, albums..." aria-label="Search" autocomplete="off">
                <button class="btn btn-outline-primary" type="button" tabindex="-1">Search</button>
            </form>
            <?php if ($rating_message) echo $rating_message; ?>
            <ul class="song-list" id="songList">
                <?php
                $songs->data_seek(0);
                while($song = $songs->fetch_assoc()): ?>
                <li>
                    <span class="song-info">
                        <span class="song-title"><?= htmlspecialchars($song['title']) ?></span>
                        <span class="song-artist">by <?= htmlspecialchars($song['firstname'].' '.$song['lastname']) ?></span>
                    </span>
                    <audio controls>
                        <source src="<?= htmlspecialchars($song['file_path']) ?>" type="audio/mpeg">
                        Your browser does not support the audio element.
                    </audio>
                    <!-- Rating stars -->
                    <form method="POST" class="rate-form" style="display:inline-block;">
                        <input type="hidden" name="song_id" value="<?= $song['id'] ?>">
                        <div class="rating-stars">
                            <?php
                            $current_rating = isset($user_ratings[$song['id']]) ? $user_ratings[$song['id']] : 0;
                            for ($i = 1; $i <= 5; $i++): ?>
                                <button type="submit" name="rating" value="<?= $i ?>" class="star-btn" style="background:none;border:none;padding:0;">
                                    <i class="bi <?= $i <= $current_rating ? 'bi-star-fill' : 'bi-star' ?>" style="color:<?= $i <= $current_rating ? '#FFD700' : '#ccc' ?>;font-size:1.3rem;"></i>
                                </button>
                            <?php endfor; ?>
                        </div>
                        <input type="hidden" name="rate_song" value="1">
                        <span class="avg-rating">
                            <?php if (isset($avg_ratings[$song['id']])): ?>
                                <?= $avg_ratings[$song['id']] ?> / 5
                            <?php endif; ?>
                        </span>
                        <?php if ($current_rating): ?>
                            <button type="submit" name="remove_rating" class="btn btn-outline-danger btn-sm ms-2 remove-rating-btn" title="Remove your rating">
                                <i class="bi bi-x-circle"></i>
                            </button>
                        <?php endif; ?>
                    </form>
                    <!-- Add to playlist dropdown -->
                    <div class="dropdown song-actions">
                        <button class="btn btn-outline-primary btn-sm dropdown-toggle" type="button" id="playlistDropdown<?= $song['id'] ?>" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-plus"></i> Add to Playlist
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="playlistDropdown<?= $song['id'] ?>">
                            <?php foreach($playlists_arr as $pl): ?>
                                <li>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="playlist_id" value="<?= $pl['id'] ?>">
                                        <input type="hidden" name="song_id" value="<?= $song['id'] ?>">
                                        <button type="submit" name="add_to_playlist" class="dropdown-item">
                                            <?= htmlspecialchars($pl['name']) ?>
                                        </button>
                                    </form>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </li>
                <?php endwhile; ?>
            </ul>
            <ul class="album-list" id="albumSearchResults" style="display:none;"></ul>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Search functionality for songs and albums
    document.addEventListener('DOMContentLoaded', function() {
        var searchInput = document.getElementById('mainSongSearch');
        var songList = document.getElementById('songList');
        var albumSearchResults = document.getElementById('albumSearchResults');
        var albumData = [
            <?php foreach ($albums_with_songs as $album): ?>
            {
                id: <?= $album['id'] ?>,
                name: "<?= addslashes($album['name']) ?>"
            },
            <?php endforeach; ?>
        ];
        searchInput.addEventListener('input', function() {
            let filter = this.value.toLowerCase().trim();
            let showAlbums = false;
            // Filter songs
            let items = document.querySelectorAll('#songList > li');
            items.forEach(function(li) {
                let title = li.querySelector('.song-title') ? li.querySelector('.song-title').textContent.toLowerCase() : '';
                let artist = li.querySelector('.song-artist') ? li.querySelector('.song-artist').textContent.toLowerCase() : '';
                if (title.includes(filter) || artist.includes(filter)) {
                    li.style.display = '';
                } else {
                    li.style.display = 'none';
                }
            });
            // Filter albums
            albumSearchResults.innerHTML = '';
            if (filter.length > 0) {
                albumData.forEach(function(album) {
                    if (album.name.toLowerCase().includes(filter)) {
                        showAlbums = true;
                        var li = document.createElement('li');
                        li.className = "album-list-item";
                        li.style = "background:rgba(30,30,30,0.85);border-radius:14px;margin-bottom:18px;padding:18px 20px;";
                        li.innerHTML = '<a href="album_view.php?id=' + album.id + '" style="color:#fff;text-decoration:underline;font-size:1.15rem;font-weight:600;">' + album.name + '</a>';
                        albumSearchResults.appendChild(li);
                    }
                });
            }
            albumSearchResults.style.display = showAlbums ? '' : 'none';
        });
    });

    // Autoplay next song in the list (works for main song list, albums, playlists)
    document.addEventListener('DOMContentLoaded', function() {
        function setupAutoplayNext(selector) {
            var lists = document.querySelectorAll(selector);
            lists.forEach(function(list) {
                var audios = list.querySelectorAll('audio');
                audios.forEach(function(audio, idx) {
                    audio.addEventListener('ended', function() {
                        // Find the next audio in the same list
                        var next = audios[idx + 1];
                        if (next) {
                            next.play();
                            next.scrollIntoView({behavior: "smooth", block: "center"});
                        }
                    });
                });
            });
        }
        // For main song list
        setupAutoplayNext('.song-list');
        // For album song lists (if you have them)
        setupAutoplayNext('.album-song-list');
        // For playlist song lists (if you have them)
        setupAutoplayNext('.playlist-song-list');
    });

    // Pause other audio elements when one is played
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
