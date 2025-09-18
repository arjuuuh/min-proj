<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'listener') {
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
    // Only allow deleting own playlist
    $del = $conn->prepare("DELETE FROM playlists WHERE id = ? AND user_id = ?");
    $del->bind_param("ii", $playlist_id, $_SESSION['user_id']);
    $del->execute();
    $del->close();
    // Delete songs from playlist_songs table as well
    $del_songs = $conn->prepare("DELETE FROM playlist_songs WHERE playlist_id = ?");
    $del_songs->bind_param("i", $playlist_id);
    $del_songs->execute();
    $del_songs->close();
    // Refresh to update the playlist list
    header("Location: listener_dashboard.php");
    exit();
}

// Handle adding song to playlist
$song_add_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_playlist'])) {
    $playlist_id = intval($_POST['playlist_id']);
    $song_id = intval($_POST['song_id']);
    // Prevent duplicate entries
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

// Handle rating submission
$rating_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rate_song'])) {
    $song_id = intval($_POST['song_id']);
    $rating = intval($_POST['rating']);
    $user_id = $_SESSION['user_id'];
    if ($rating >= 1 && $rating <= 5) {
        // Insert or update rating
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

// Fetch user playlists
$playlists = $conn->prepare("SELECT id, name FROM playlists WHERE user_id = ?");
$playlists->bind_param("i", $_SESSION['user_id']);
$playlists->execute();
$playlists_result = $playlists->get_result();

// Fetch albums for listeners (all artist albums)
$albums_result = $conn->query("SELECT a.id, a.name, u.firstname, u.lastname FROM albums a JOIN users u ON a.artist_id = u.id ORDER BY a.created_at DESC");
$albums_with_songs = [];
foreach ($albums_result as $album) {
    $albums_with_songs[] = [
        'id' => $album['id'],
        'name' => $album['name'],
        'artist' => $album['firstname'] . ' ' . $album['lastname']
    ];
}

// Fetch ratings for current user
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
    <title>Listener Dashboard - SoundNext</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Bootstrap CSS & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        /* --- Main Dashboard Styles --- */
body {
    min-height: 100vh;
    background-size: cover;
    font-family: 'Segoe UI', Arial, sans-serif;
    color: #fff;
    background: rgba(0, 0, 0, 0.05);
}
.navbar {
    background: rgb(0, 0, 0);
    border-bottom: 2px solid rgb(255, 255, 255);
}
.navbar-brand {
    color: rgb(255, 255, 255) !important;
    font-weight: 700;
    font-size: 2rem;
    letter-spacing: 2px;
}
.dashboard-section {
    background: rgba(0, 0, 0, 0.40);
    border-radius: 20px;
    box-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.05);
    padding: 32px 24px;
    margin-top: 32px;
    background: transparent;
}
.search-bar-top {
    max-width: 50%;
    margin: 20px auto;
    position: relative;
}
.btn-spotify {
    background: rgb(0, 0, 0);
    color: #fff;
    border-radius: 2px;
    font-weight: 600;
    padding: 8px 28px;
    border: none;
    transition: background 0.2s;
}
.btn-spotify:hover {
    background: rgb(24, 69, 184);
    color: #fff;
}

/* --- Playlist Section --- */
.playlist-section {
    background: rgba(0, 0, 0, 0.07);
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
    background: rgba(0, 0, 0, 0.13);
    border-radius: 10px;
    padding: 8px 14px;
    margin-bottom: 8px;
    font-weight: 500;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

/* --- Song List Styles --- */
.song-list {
    list-style: none;
    padding: 0;
}
.song-list li {
    background: rgba(0, 0, 0, 0.85);
    border-radius: 14px;
    margin-bottom: 18px;
    padding: 18px 20px;
    display: flex;
    align-items: center;
    justify-content: flex-start;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.09);
    transition: background 0.2s;
    gap: 24px;
    flex-wrap: wrap;
}
.song-list li:hover {
    background: rgba(0, 0, 0, 0.87);
}
.song-info {
    min-width: 0;
    flex: 1 1 220px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    margin-right: 12px;
}
.song-title {
    font-size: 1.18rem;
    font-weight: 700;
    color: #fff;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 320px;
    display: block;
    letter-spacing: 0.5px;
}
.song-artist {
    color: #1db954;
    font-size: 1rem;
    margin-top: 2px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 320px;
    display: block;
    font-weight: 500;
}
audio {
    width: 300px;
    margin-left: auto;
    outline: none;
}
audio::-webkit-media-controls-play-button {
    background-color: #1db954;
    border-radius: 50%;
    transition: background 0.2s;
}

/* --- Rating Stars Styles --- */
.rate-form {
    vertical-align: middle;
    display: flex;
    align-items: center;
    gap: 8px;
    margin-left: 10px;
}
.rating-stars {
    display: inline-flex;
    align-items: center;
    gap: 2px;
}
.star-btn:hover i,
.star-btn:focus i {
    color: #FFD700 !important;
    transform: scale(1.2);
}
.avg-rating {
    font-size: 1rem;
    font-weight: 600;
    color: #FFD700;
    margin-left: 4px;
}

/* --- Responsive Styles --- */
@media (max-width: 768px) {
    .dashboard-section {
        padding: 12px 4px;
    }
    .song-list li {
        flex-direction: column;
        align-items: flex-start;
        padding: 14px 8px;
        gap: 8px;
    }
    .song-title, .song-artist {
        max-width: 90vw;
    }
    audio {
        width: 2000px;
        margin-left: 0;
        margin-top: 8px;
    }
    .rate-form {
        margin-left: 0;
        margin-top: 8px;
    }
}

/* --- Video Background Styles --- */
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

/* --- Suggestion Box Styles --- */
#suggestionBox {
    position: absolute;
    left: 0;
    right: 0;
    z-index: 10;
}
#suggestionBox ul {
    background: rgba(0,0,0,0.85);
    border-radius: 8px;
    margin: 2px 0 0 0;
    padding: 6px 0;
    list-style: none;
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
    color: #fff;
}
#suggestionBox li {
    padding: 6px 18px;
    cursor: pointer;
}
#suggestionBox li:hover {
    background: rgba(24, 69, 184, 0.2);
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
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.album-title {
    font-size: 1.15rem;
    font-weight: 600;
    color: #fff;
}
.album-artist {
    color: #1db954;
    font-size: 1rem;
    margin-left: 8px;
    font-weight: 500;
}
.album-link {
    color: #fff;
    text-decoration: underline;
    font-size: 1.15rem;
    font-weight: 600;
}
@media (max-width: 768px) {
    .album-section {
        padding: 14px 4px;
    }
    .album-header {
        font-size: 1.2rem;
    }
    .album-list li {
        flex-direction: column;
        align-items: flex-start;
        padding: 14px 8px;
    }
    .album-title {
        font-size: 1.08rem;
    }
}
    </style>
</head>
<body>
<!-- Video Background -->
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
<!-- Search Bar at Top -->
<div class="search-bar-top">
    <form class="d-flex mb-3" onsubmit="return false;">
        <input class="form-control me-2" type="search" id="mainSongSearch" placeholder="Search for songs, artists, albums..." aria-label="Search" autocomplete="off">
        <button class="btn btn-outline-primary" type="button" tabindex="-1">Search</button>
    </form>
    <div id="suggestionBox"></div>
</div>
<div class="container">
    <div class="dashboard-section">
        <h2 class="mb-4"><i class="bi bi-music-note-beamed"></i> Welcome, <?= htmlspecialchars($_SESSION['firstname']) ?>!</h2>
        <?php if ($playlist_message) echo $playlist_message; ?>
        <?php if ($song_add_message) echo $song_add_message; ?>
        <?php if ($rating_message) echo $rating_message; ?>
        <div class="row">
            <!-- Playlist Section -->
            <div class="col-md-4 playlist-section">
                <h4><i class="bi bi-list-ul"></i> Your Playlists</h4>
                <form method="POST" class="mb-3">
                    <div class="input-group">
                        <input type="text" name="playlist_name" class="form-control" placeholder="New Playlist Name" required>
                        <button type="submit" name="create_playlist" class="btn btn-spotify">Create</button>
                    </div>
                </form>
                <ul class="playlist-list">
                    <?php while($pl = $playlists_result->fetch_assoc()): ?>
                        <li>
                            <span>
                                <i class="bi bi-music-note-list"></i>
                                <a href="playlist_view.php?id=<?= $pl['id'] ?>" target="_blank" style="color:#fff;text-decoration:underline;">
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
                    <?php endwhile; ?>
                </ul>
            </div>
            <!-- Albums Section (move to top, left of songs) -->
            <div class="col-md-8">
                <div class="album-section mb-4">
                    <div class="album-header"><i class="bi bi-collection"></i> Albums</div>
                    <ul class="album-list">
                        <?php foreach ($albums_with_songs as $album): ?>
                            <li>
                                <div class="album-title">
                                    <a href="album_view.php?id=<?= $album['id'] ?>" class="album-link"><?= htmlspecialchars($album['name']) ?></a>
                                    <span class="album-artist">by <?= htmlspecialchars($album['artist']) ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <h4><i class="bi bi-disc"></i> All Songs</h4>
                <ul class="song-list" id="songList">
                    <?php
                    // Re-fetch playlists for song add dropdown
                    $playlists = $conn->prepare("SELECT id, name FROM playlists WHERE user_id = ?");
                    $playlists->bind_param("i", $_SESSION['user_id']);
                    $playlists->execute();
                    $playlists_result2 = $playlists->get_result();
                    $playlists_arr = [];
                    while($pl = $playlists_result2->fetch_assoc()) {
                        $playlists_arr[] = $pl;
                    }
                    $songs->data_seek(0); // reset pointer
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
                        <form method="POST" class="rate-form ajax-rate-form" data-song-id="<?= $song['id'] ?>">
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
                        <?php if (count($playlists_arr)): ?>
                        <form method="POST" style="display:inline-block; margin-left:10px;">
                            <input type="hidden" name="song_id" value="<?= $song['id'] ?>">
                            <select name="playlist_id" required style="border-radius:5px;padding:3px 8px;">
                                <option value="" disabled selected>Add to Playlist</option>
                                <?php foreach($playlists_arr as $plopt): ?>
                                    <option value="<?= $plopt['id'] ?>"><?= htmlspecialchars($plopt['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" name="add_to_playlist" class="btn btn-sm btn-outline-light" style="margin-left:3px;">Add</button>
                        </form>
                        <?php endif; ?>
                    </li>
                    <?php endwhile; ?>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Suggestions array for autocomplete -->
<script>
var suggestions = [
<?php
$songs->data_seek(0);
while($song = $songs->fetch_assoc()):
    $title = htmlspecialchars($song['title'], ENT_QUOTES);
    $artist = htmlspecialchars($song['firstname'].' '.$song['lastname'], ENT_QUOTES);
    echo "'$title', '$artist',";
endwhile;
?>
];
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var searchInput = document.getElementById('mainSongSearch');
    var suggestionBox = document.getElementById('suggestionBox');

    searchInput.addEventListener('input', function() {
        let filter = this.value.trim().toLowerCase();
        // Smart suggestion dropdown
        suggestionBox.innerHTML = '';
        if (filter.length === 0) return;
        let matches = suggestions.filter(function(s) {
            return s.toLowerCase().includes(filter);
        }).slice(0, 6);
        if (matches.length) {
            let list = document.createElement('ul');
            matches.forEach(function(s) {
                let item = document.createElement('li');
                item.textContent = s;
                item.addEventListener('mousedown', function(e) {
                    searchInput.value = s;
                    suggestionBox.innerHTML = '';
                    searchInput.dispatchEvent(new Event('input'));
                });
                list.appendChild(item);
            });
            suggestionBox.appendChild(list);
        }
        // Song list filter
        let items = document.querySelectorAll('#songList li');
        items.forEach(function(li) {
            let titleElem = li.querySelector('.song-title');
            let artistElem = li.querySelector('.song-artist');
            let title = titleElem ? titleElem.textContent.trim().toLowerCase() : '';
            let artist = artistElem ? artistElem.textContent.trim().toLowerCase() : '';
            if (filter === '' || title.includes(filter) || artist.includes(filter)) {
                li.style.display = '';
            } else {
                li.style.display = 'none';
            }
        });
    });

    // Hide suggestions when clicking outside
    document.addEventListener('click', function(e) {
        if (!suggestionBox.contains(e.target) && e.target !== searchInput) {
            suggestionBox.innerHTML = '';
        }
    });
});
</script>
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
// Hide alert messages after 2 seconds
setTimeout(function() {
    var alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        alert.style.transition = "opacity 0.5s";
        alert.style.opacity = 0;
        setTimeout(function() {
            alert.style.display = "none";
        }, 500);
    });
}, 2000);
</script>
<style>
.remove-rating-btn {
    border-radius: 50px;
    padding: 2px 10px;
    font-size: 1.1rem;
    color: #fff;
    border: 1px solid #dc3545;
    background: transparent;
    transition: background 0.2s, color 0.2s;
}
.remove-rating-btn:hover, .remove-rating-btn:focus {
    background: #dc3545;
    color: #fff;
    border-color: #dc3545;
}
.album-section {
    background: linear-gradient(135deg, #232526 0%, #1a1a1a 100%);
    border-radius: 20px;
    box-shadow: 0 8px 32px 0 rgba(0,0,0,0.18);
    padding: 32px 24px;
    margin-bottom: 32px;
}
.album-header {
    color: #fff;
    font-size: 1.6rem;
    font-weight: 700;
    margin-bottom: 18px;
    letter-spacing: 1px;
    text-shadow: 0 2px 8px rgba(30,185,84,0.10);
}
.album-list {
    list-style: none;
    padding: 0;
    margin: 0;
}
.album-list li {
    background: rgba(30,30,30,0.92);
    border-radius: 14px;
    margin-bottom: 18px;
    padding: 18px 20px;
    display: flex;
    align-items: center;
    transition: box-shadow 0.2s, background 0.2s;
    box-shadow: 0 2px 8px rgba(30,185,84,0.08);
}
.album-list li:hover {
    background: rgba(30,185,84,0.08);
    box-shadow: 0 8px 24px rgba(30,185,84,0.13);
}
.album-title {
    font-size: 1.18rem;
    font-weight: 700;
    color: #fff;
    letter-spacing: 0.5px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.album-link {
    color: #fff;
    text-decoration: underline;
    font-size: 1.18rem;
    font-weight: 700;
    transition: color 0.2s;
}
.album-link:hover {
    color: #1db954;
    text-decoration: underline;
}
.album-artist {
    color: #1db954;
    font-size: 1rem;
    margin-left: 10px;
    font-weight: 500;
    letter-spacing: 0.5px;
}
@media (max-width: 768px) {
    .album-section {
        padding: 14px 4px;
    }
    .album-header {
        font-size: 1.2rem;
    }
    .album-list li {
        flex-direction: column;
        align-items: flex-start;
        padding: 14px 8px;
    }
    .album-title {
        font-size: 1.08rem;
    }
}
</style>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var searchInput = document.getElementById('mainSongSearch');
    var songList = document.getElementById('songList');
    var albumSearchResults = document.getElementById('albumSearchResults');
    var albumData = [
        <?php foreach ($albums_with_songs as $album): ?>
        {
            id: <?= $album['id'] ?>,
            name: "<?= addslashes($album['name']) ?>",
            artist: "<?= addslashes($album['artist']) ?>"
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
                if (album.name.toLowerCase().includes(filter) || album.artist.toLowerCase().includes(filter)) {
                    showAlbums = true;
                    var li = document.createElement('li');
                    li.className = "album-list-item";
                    li.style = "background:rgba(30,30,30,0.85);border-radius:14px;margin-bottom:18px;padding:18px 20px;";
                    li.innerHTML = '<a href="album_view.php?id=' + album.id + '" style="color:#fff;text-decoration:underline;font-size:1.15rem;font-weight:600;">' + album.name + '</a>' +
                        '<span style="color:#1db954;font-size:1rem;margin-left:8px;font-weight:500;">by ' + album.artist + '</span>';
                    albumSearchResults.appendChild(li);
                }
            });
        }
        albumSearchResults.style.display = showAlbums ? '' : 'none';
    });
});
</script>
<script>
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
</script>
</body>
</html>