<?php 
require_once '../includes/header.php';

if ($db) {
    ensureFilmsSchema($db);
}

$isAjax = !empty($_POST['ajax_upload']) || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
$error = '';
$film_id = $_GET['id'] ?? null;

if (!$film_id) {
    redirect('index.php');
}

// Handle Photo Deletion
if (isset($_GET['delete_photo'])) {
    $photo_id = (int)$_GET['delete_photo'];
    try {
        $stmt = $db->prepare("SELECT photo_path FROM film_photos WHERE id = ? AND film_id = ?");
        if ($stmt) {
            $stmt->execute([$photo_id, $film_id]);
            $photo = $stmt->fetch();
            if ($photo) {
                $filePath = __DIR__ . '/../../' . $photo['photo_path'];
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
                $db->prepare("DELETE FROM film_photos WHERE id = ?")->execute([$photo_id]);
                setFlash('success', 'Photo deleted successfully.');
                redirect('edit.php?id=' . $film_id);
            }
        }
    } catch (PDOException $e) {
        // Table doesn't exist yet
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = sanitize($_POST['title']);
    $director = sanitize($_POST['director']);
    $year = normalizeYear($_POST['year'] ?? 0);
    $genre = sanitize($_POST['genre']);
    $duration = sanitize($_POST['duration']);
    $synopsis = sanitize($_POST['synopsis']);
    $age_rating = sanitize($_POST['age_rating'] ?? '');
    $rating_score = floatval($_POST['rating_score'] ?? 0);
    $rating_count = sanitize($_POST['rating_count'] ?? '');
    $popularity_score = intval($_POST['popularity_score'] ?? 0);
    $writers = sanitize($_POST['writers'] ?? '');
    $tagline = sanitize($_POST['tagline'] ?? '');
    $trailer_url = sanitize($_POST['trailer_url'] ?? '');
    $language = sanitize($_POST['language'] ?? '');
    $country = sanitize($_POST['country'] ?? '');
    $festival_status = sanitize($_POST['festival_status'] ?? 'Official Selection');
    $awards = sanitize($_POST['awards'] ?? '');
    $is_featured = !empty($_POST['is_featured']) ? 1 : 0;
    
    // New Extended Fields
    $directors_statement = sanitize($_POST['directors_statement'] ?? '');
    $cinematographer = sanitize($_POST['cinematographer'] ?? '');
    $composer = sanitize($_POST['composer'] ?? '');
    $editor = sanitize($_POST['editor'] ?? '');
    $production_company = sanitize($_POST['production_company'] ?? '');
    $press_quotes = sanitize($_POST['press_quotes'] ?? '');
    $budget = sanitize($_POST['budget'] ?? '');
    $filming_locations = sanitize($_POST['filming_locations'] ?? '');
    $aspect_ratio = sanitize($_POST['aspect_ratio'] ?? '');
    $sound_mix = sanitize($_POST['sound_mix'] ?? '');

    if (empty($title) || empty($director)) {
        $error = "Title and Director are required.";
    } elseif (!isValidEditionYear($year)) {
        $error = "Please enter a valid release year (e.g. " . date('Y') . ").";
    } else {
        // Handle Poster & Banner Upload
        $posterQuery = "";
        $bannerQuery = "";
        $params = [
            $title, $director, $year, $genre, $duration, $synopsis, 
            $age_rating, $rating_score, $rating_count, $popularity_score, 
            $writers, $tagline, $trailer_url, $language, $country,
            $festival_status, $awards, $is_featured, $directors_statement, 
            $cinematographer, $composer, $editor, $production_company, 
            $press_quotes, $budget, $filming_locations, $aspect_ratio, $sound_mix
        ];
        
        if (isset($_FILES['poster']) && $_FILES['poster']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/../../assets/uploads/posters/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            $fileExtension = pathinfo($_FILES['poster']['name'], PATHINFO_EXTENSION);
            $newFileName = createSlug($title) . '-' . time() . '.' . $fileExtension;
            $uploadFilePath = $uploadDir . $newFileName;
            
            if (move_uploaded_file($_FILES['poster']['tmp_name'], $uploadFilePath)) {
                $posterQuery = ", poster = ?";
                $params[] = $newFileName;
            } else {
                $error = "Failed to upload poster image.";
            }
        } elseif (!empty($_POST['poster_url'])) {
            $posterQuery = ", poster = ?";
            $params[] = trim($_POST['poster_url']);
        }

        if (empty($error) && isset($_FILES['banner']) && $_FILES['banner']['error'] === UPLOAD_ERR_OK) {
            $bannerDir = __DIR__ . '/../../assets/uploads/films/';
            if (!is_dir($bannerDir)) {
                mkdir($bannerDir, 0777, true);
            }
            $bannerExt = pathinfo($_FILES['banner']['name'], PATHINFO_EXTENSION);
            $newBannerName = createSlug($title) . '-banner-' . time() . '.' . $bannerExt;
            if (move_uploaded_file($_FILES['banner']['tmp_name'], $bannerDir . $newBannerName)) {
                $bannerQuery = ", banner = ?";
                $params[] = $newBannerName;
            } else {
                $error = "Failed to upload banner image.";
            }
        } elseif (!empty($_POST['banner_url'])) {
            $bannerQuery = ", banner = ?";
            $params[] = trim($_POST['banner_url']);
        }
        
        if (empty($error) && $db) {
            $params[] = $film_id; // For WHERE clause
            $success = false;
            try {
                $stmt = $db->prepare("UPDATE films SET title=?, director=?, year=?, genre=?, duration=?, synopsis=?, age_rating=?, rating_score=?, rating_count=?, popularity_score=?, writers=?, tagline=?, trailer_url=?, language=?, country=?, festival_status=?, awards=?, is_featured=?, directors_statement=?, cinematographer=?, composer=?, editor=?, production_company=?, press_quotes=?, budget=?, filming_locations=?, aspect_ratio=?, sound_mix=? $posterQuery $bannerQuery WHERE id=?");
                $success = $stmt->execute($params);
            } catch (PDOException $e) {
                $error = "DB Error: " . $e->getMessage();
                $success = false;
            }
            
            if ($success) {
                // Process Album Photos
                if (isset($_FILES['album_photos'])) {
                    $albumDir = __DIR__ . '/../../assets/uploads/albums/';
                    if (!file_exists($albumDir)) {
                        mkdir($albumDir, 0777, true);
                    }
                    
                    $stmtPhoto = $db->prepare("INSERT INTO film_photos (film_id, photo_path) VALUES (?, ?)");
                    foreach ($_FILES['album_photos']['tmp_name'] as $key => $tmpName) {
                        if (!empty($tmpName) && $_FILES['album_photos']['error'][$key] === UPLOAD_ERR_OK) {
                            $fileExt = strtolower(pathinfo($_FILES['album_photos']['name'][$key], PATHINFO_EXTENSION));
                            $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                            
                            if (in_array($fileExt, $allowedExts)) {
                                $newPhotoName = createSlug($title) . '-album-' . time() . '-' . $key . '.' . $fileExt;
                                $targetPath = $albumDir . $newPhotoName;
                                if (move_uploaded_file($tmpName, $targetPath)) {
                                    $stmtPhoto->execute([$film_id, 'assets/uploads/albums/' . $newPhotoName]);
                                }
                            }
                        }
                    }
                }

                respondFormSuccess($isAjax, 'index.php', 'Film updated successfully.');
            } else {
                $error = $error ?: "Failed to update film.";
            }
        }
    }

    if (!empty($error)) {
        respondFormError($isAjax, $error);
    }
}

$stmt = $db->prepare("SELECT * FROM films WHERE id = ?");
$stmt->execute([$film_id]);
$film = $stmt->fetch();

if (!$film) {
    redirect('index.php');
}

$photos = [];
try {
    $stmt = $db->prepare("SELECT * FROM film_photos WHERE film_id = ? ORDER BY created_at DESC");
    if ($stmt) {
        $stmt->execute([$film_id]);
        $photos = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    // If table doesn't exist, auto-create it
    $db->exec("CREATE TABLE IF NOT EXISTS film_photos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        film_id INT NOT NULL,
        photo_path VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
}

?>

<!-- Content Header (Page header) -->
<div class="content-header">
  <div class="container-fluid">
    <div class="row mb-2">
      <div class="col-sm-6">
        <h1 class="m-0 text-dark"><i class="fas fa-edit text-warning mr-2"></i>Edit Film</h1>
      </div>
      <div class="col-sm-6">
        <ol class="breadcrumb float-sm-right">
          <li class="breadcrumb-item"><a href="../dashboard.php">Home</a></li>
          <li class="breadcrumb-item"><a href="index.php">Manage Films</a></li>
          <li class="breadcrumb-item active">Edit Film</li>
        </ol>
      </div>
    </div>
  </div>
</div>

<!-- Main content -->
<section class="content">
  <div class="container-fluid">

    <?php if($msg = getFlash('success')): ?>
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
            <i class="icon fas fa-check"></i> <?php echo $msg; ?>
        </div>
    <?php endif; ?>

    <?php if($error): ?>
        <div class="alert alert-danger alert-dismissible">
            <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
            <i class="icon fas fa-ban"></i> <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" data-upload-progress="true">
        <div class="row">
            <!-- Left Column: Core Info -->
            <div class="col-md-8">
                <div class="card card-dark">
                    <div class="card-header">
                        <h3 class="card-title">Core Information</h3>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label>Film Title <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="fas fa-heading"></i></span>
                                </div>
                                <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($film['title']); ?>" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Director <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-user-director"></i><i class="fas fa-video"></i></span>
                                        </div>
                                        <input type="text" name="director" class="form-control" value="<?php echo htmlspecialchars($film['director']); ?>" required>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Writers</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-pen-nib"></i></span>
                                        </div>
                                        <input type="text" name="writers" class="form-control" value="<?php echo htmlspecialchars($film['writers'] ?? ''); ?>">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Release Year <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-calendar-alt"></i></span>
                                        </div>
                                        <input type="number" name="year" class="form-control" value="<?php echo htmlspecialchars($film['year']); ?>" required>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Genre</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-masks-theater"></i><i class="fas fa-theater-masks"></i></span>
                                        </div>
                                        <input type="text" name="genre" class="form-control" value="<?php echo htmlspecialchars($film['genre'] ?? ''); ?>">
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Duration</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-clock"></i></span>
                                        </div>
                                        <input type="text" name="duration" class="form-control" value="<?php echo htmlspecialchars($film['duration'] ?? ''); ?>">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Tagline</label>
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="fas fa-quote-left"></i></span>
                                </div>
                                <input type="text" name="tagline" class="form-control" value="<?php echo htmlspecialchars($film['tagline'] ?? ''); ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Synopsis</label>
                            <textarea name="synopsis" class="form-control" rows="5"><?php echo htmlspecialchars($film['synopsis'] ?? ''); ?></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Language</label>
                                    <input type="text" name="language" class="form-control" value="<?php echo htmlspecialchars($film['language'] ?? ''); ?>" placeholder="e.g., Bengali, Hindi">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Country</label>
                                    <input type="text" name="country" class="form-control" value="<?php echo htmlspecialchars($film['country'] ?? ''); ?>" placeholder="e.g., India, Bangladesh">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Festival Status / Laurel</label>
                                    <?php $curStatus = $film['festival_status'] ?? 'Official Selection'; ?>
                                    <select name="festival_status" class="form-control">
                                        <?php foreach (['Official Selection', 'Winner', 'Jury Award', 'Special Mention', 'Finalist'] as $st): ?>
                                            <option value="<?php echo $st; ?>" <?php echo ($curStatus === $st) ? 'selected' : ''; ?>><?php echo $st; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Awards &amp; Honors</label>
                            <input type="text" name="awards" class="form-control" value="<?php echo htmlspecialchars($film['awards'] ?? ''); ?>" placeholder="e.g., Best Short Film 2026">
                        </div>

                        <div class="custom-control custom-switch mt-2">
                            <input type="checkbox" class="custom-control-input" id="isFeaturedSwitch" name="is_featured" value="1" <?php echo !empty($film['is_featured']) ? 'checked' : ''; ?>>
                            <label class="custom-control-label font-weight-bold" for="isFeaturedSwitch">Feature on Homepage Selection</label>
                        </div>
                    </div>
                </div>

                <!-- Extended Crew Card -->
                <div class="card card-dark mt-4">
                    <div class="card-header">
                        <h3 class="card-title">Extended Cast & Crew</h3>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Cinematographer</label>
                                    <input type="text" name="cinematographer" class="form-control" value="<?php echo htmlspecialchars($film['cinematographer'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Composer / Music</label>
                                    <input type="text" name="composer" class="form-control" value="<?php echo htmlspecialchars($film['composer'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Editor</label>
                                    <input type="text" name="editor" class="form-control" value="<?php echo htmlspecialchars($film['editor'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                        <div class="form-group mt-2">
                            <label>Director's Statement / Vision</label>
                            <textarea name="directors_statement" class="form-control" rows="4"><?php echo htmlspecialchars($film['directors_statement'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Production Details Card -->
                <div class="card card-dark mt-4">
                    <div class="card-header">
                        <h3 class="card-title">Production & Press</h3>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Production Company</label>
                                    <input type="text" name="production_company" class="form-control" value="<?php echo htmlspecialchars($film['production_company'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Filming Locations</label>
                                    <input type="text" name="filming_locations" class="form-control" value="<?php echo htmlspecialchars($film['filming_locations'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Budget / Box Office</label>
                                    <input type="text" name="budget" class="form-control" value="<?php echo htmlspecialchars($film['budget'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Aspect Ratio</label>
                                    <input type="text" name="aspect_ratio" class="form-control" value="<?php echo htmlspecialchars($film['aspect_ratio'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Sound Mix</label>
                                    <input type="text" name="sound_mix" class="form-control" value="<?php echo htmlspecialchars($film['sound_mix'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                        <div class="form-group mt-2">
                            <label>Press & Critic Quotes</label>
                            <textarea name="press_quotes" class="form-control" rows="3"><?php echo htmlspecialchars($film['press_quotes'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Right Column: Media & Meta -->
            <div class="col-md-4">
                <div class="card card-dark">
                    <div class="card-header">
                        <h3 class="card-title">Media & Ratings</h3>
                    </div>
                    <div class="card-body">
                        
                        <?php if (!empty($film['poster'])): 
                            $posterSrc = (strpos($film['poster'], 'http') === 0) ? $film['poster'] : '../../assets/uploads/posters/' . $film['poster'];
                        ?>
                        <div class="mb-3 text-center">
                            <img src="<?php echo htmlspecialchars($posterSrc); ?>" class="img-thumbnail" style="max-height: 150px;" alt="Poster">
                        </div>
                        <?php endif; ?>

                        <div class="form-group">
                            <label>Update Poster Image</label>
                            <div class="custom-file mb-2">
                                <input type="file" name="poster" class="custom-file-input" id="posterInput" accept="image/*">
                                <label class="custom-file-label" for="posterInput">Choose file to upload</label>
                            </div>
                            <div class="input-group input-group-sm">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="fas fa-link mr-1"></i> Or Poster URL</span>
                                </div>
                                <input type="text" name="poster_url" class="form-control" value="<?php echo htmlspecialchars($film['poster'] ?? ''); ?>" placeholder="https://... or assets/uploads/posters/...">
                            </div>
                            <small class="text-muted mt-1 d-block">Upload an image file or paste an image URL directly.</small>
                        </div>

                        <div class="form-group mt-3">
                            <label>Update Hero Banner Image</label>
                            <div class="custom-file mb-2">
                                <input type="file" name="banner" class="custom-file-input" id="bannerInput" accept="image/*">
                                <label class="custom-file-label" for="bannerInput">Choose banner to upload</label>
                            </div>
                            <div class="input-group input-group-sm">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="fas fa-link mr-1"></i> Or Banner URL</span>
                                </div>
                                <input type="text" name="banner_url" class="form-control" value="<?php echo htmlspecialchars($film['banner'] ?? ''); ?>" placeholder="https://... or filename">
                            </div>
                        </div>

                        <div class="form-group mt-3">
                            <label>Trailer URL</label>
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="fab fa-youtube text-danger"></i></span>
                                </div>
                                <input type="url" name="trailer_url" class="form-control" value="<?php echo htmlspecialchars($film['trailer_url'] ?? ''); ?>">
                            </div>
                            <small class="text-muted mt-1 d-block">YouTube link or direct video URL.</small>
                        </div>

                        <div class="form-group mt-3 border p-3 bg-light rounded">
                            <label><i class="fas fa-images mr-1"></i> Album Photos</label>
                            <?php if (!empty($photos)): ?>
                                <div class="d-flex flex-wrap gap-2 mb-3" style="gap: 10px;">
                                    <?php foreach ($photos as $p): ?>
                                    <div class="position-relative" style="width: 80px; height: 80px;">
                                        <img src="../../<?php echo htmlspecialchars($p['photo_path']); ?>" style="width: 100%; height: 100%; object-fit: cover; border-radius: 4px;">
                                        <a href="edit.php?id=<?php echo $film['id']; ?>&delete_photo=<?php echo $p['id']; ?>" class="btn btn-danger btn-xs position-absolute" style="top: -5px; right: -5px; border-radius: 50%;" onclick="return confirm('Delete this photo?');"><i class="fas fa-times"></i></a>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="custom-file">
                                <input type="file" name="album_photos[]" class="custom-file-input" id="albumInput" accept="image/*" multiple>
                                <label class="custom-file-label" for="albumInput">Add multiple photos...</label>
                            </div>
                        </div>

                        <hr>
                        <label class="text-muted text-uppercase small font-weight-bold">IMDb Style Metadata</label>

                        <div class="form-group mt-2">
                            <label>Age Rating</label>
                            <input type="text" name="age_rating" class="form-control" value="<?php echo htmlspecialchars($film['age_rating'] ?? ''); ?>">
                        </div>

                        <div class="row">
                            <div class="col-6">
                                <div class="form-group">
                                    <label>Rating Score</label>
                                    <div class="input-group">
                                        <input type="number" step="0.1" name="rating_score" class="form-control" value="<?php echo htmlspecialchars($film['rating_score'] ?? ''); ?>">
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-star text-warning"></i></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="form-group">
                                    <label>Popularity Score</label>
                                    <input type="number" name="popularity_score" class="form-control" value="<?php echo htmlspecialchars($film['popularity_score'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Total Rating Count</label>
                            <input type="text" name="rating_count" class="form-control" value="<?php echo htmlspecialchars($film['rating_count'] ?? ''); ?>">
                        </div>

                    </div>
                    <div class="px-3 upload-progress-anchor"></div>
                    <div class="card-footer bg-white text-right">
                        <a href="index.php" class="btn btn-default mr-2">Cancel</a>
                        <button type="submit" class="btn btn-warning font-weight-bold"><i class="fas fa-save mr-1"></i> Update Film</button>
                    </div>
                </div>
            </div>

        </div>
    </form>
  </div>
</section>

<!-- Custom Script for File Input -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Show selected file name in custom file input (Poster)
    var posterInput = document.getElementById('posterInput');
    if(posterInput) {
        posterInput.addEventListener('change', function(e){
            if (e.target.files.length > 0) {
                var fileName = e.target.files[0].name;
                var nextSibling = e.target.nextElementSibling;
                nextSibling.innerText = fileName;
            }
        });
    }

    // Show selected file name in custom file input (Banner)
    var bannerInput = document.getElementById('bannerInput');
    if(bannerInput) {
        bannerInput.addEventListener('change', function(e){
            if (e.target.files.length > 0) {
                e.target.nextElementSibling.innerText = e.target.files[0].name;
            }
        });
    }

    // Show multiple files count in custom file input (Album)
    var albumInput = document.getElementById('albumInput');
    if(albumInput) {
        albumInput.addEventListener('change', function(e){
            var filesCount = e.target.files.length;
            var nextSibling = e.target.nextElementSibling;
            if (filesCount > 1) {
                nextSibling.innerText = filesCount + ' files selected';
            } else if (filesCount === 1) {
                nextSibling.innerText = e.target.files[0].name;
            } else {
                nextSibling.innerText = 'Add multiple photos...';
            }
        });
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>
