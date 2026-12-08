<?php 
require_once '../includes/header.php';

if ($db) {
    ensureGallerySchema($db);
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (!$id) {
    redirect('index.php');
}

$stmt = $db->prepare("SELECT * FROM gallery WHERE id = ?");
$stmt->execute([$id]);
$photo = $stmt->fetch();
if (!$photo) {
    redirect('index.php');
}

$galleryCategories = [
    'General',
    'Award Ceremony',
    'Red Carpet',
    'Film Screening',
    'Masterclass',
    'Panel Discussion',
    'Behind the Scenes',
    'Festival Highlights'
];

$isAjax = !empty($_POST['ajax_upload']) || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = sanitize($_POST['title'] ?? '');
    $year = normalizeYear($_POST['year'] ?? 0);
    $category = sanitize($_POST['category'] ?? 'General');
    if (empty($category)) {
        $category = 'General';
    }

    if (empty($title)) {
        $error = "Photo title is required.";
    } elseif (!isValidEditionYear($year)) {
        $error = "Please enter a valid edition year.";
    } else {
        $imageName = $photo['image'];

        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/../../assets/uploads/gallery/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            if (!in_array($ext, $allowedExts, true)) {
                $error = "Unsupported image format. Allowed: JPG, PNG, WEBP, GIF.";
            } else {
                $newFileName = 'gallery_' . time() . '_' . uniqid() . '.' . $ext;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . $newFileName)) {
                    // Remove old local file if replaced
                    if (!empty($photo['image']) && strpos($photo['image'], 'http') !== 0) {
                        $oldPath = $uploadDir . $photo['image'];
                        if (file_exists($oldPath)) {
                            @unlink($oldPath);
                        }
                    }
                    $imageName = $newFileName;
                } else {
                    $error = "Failed to upload replacement image.";
                }
            }
        }

        if (empty($error) && $db) {
            try {
                $stmtUpd = $db->prepare("UPDATE gallery SET title = ?, year = ?, category = ?, image = ? WHERE id = ?");
                if ($stmtUpd->execute([$title, $year, $category, $imageName, $id])) {
                    respondFormSuccess($isAjax, 'index.php', 'Gallery photo updated successfully.');
                } else {
                    $error = "Failed to update gallery photo.";
                }
            } catch (PDOException $e) {
                $error = "Database error: " . $e->getMessage();
            }
        }
    }

    if (!empty($error)) {
        respondFormError($isAjax, $error);
    }
}
?>

<div class="content-header">
  <div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h1 class="m-0 text-dark font-weight-bold"><i class="fas fa-edit text-warning mr-2"></i>Edit Gallery Photo</h1>
        <a href="index.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-2"></i> Back to Gallery</a>
    </div>
  </div>
</div>

<section class="content"><div class="container-fluid">
    <?php if($error): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="card shadow-sm border-0">
        <div class="card-body p-4">
            <form method="POST" enctype="multipart/form-data" data-upload-progress="true">
                <div class="row">
                    <div class="col-md-4 text-center mb-3">
                        <label class="font-weight-bold d-block text-left">Current Photo</label>
                        <img src="<?php echo strpos($photo['image'], 'http') === 0 ? htmlspecialchars($photo['image']) : '../../assets/uploads/gallery/' . htmlspecialchars($photo['image']); ?>" 
                             class="img-fluid rounded border shadow-sm" style="max-height: 220px; object-fit: cover;" 
                             onerror="this.src='../../assets/images/hero-bg.png'">
                    </div>
                    <div class="col-md-8">
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label class="font-weight-bold">Photo Title / Caption <span class="text-danger">*</span></label>
                                <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($photo['title']); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="font-weight-bold">Edition Year <span class="text-danger">*</span></label>
                                <input type="number" name="year" class="form-control" value="<?php echo htmlspecialchars($photo['year']); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="font-weight-bold">Category</label>
                                <select name="category" class="form-control">
                                    <?php 
                                    $curCat = $photo['category'] ?? 'General';
                                    if (!in_array($curCat, $galleryCategories, true)) {
                                        $galleryCategories[] = $curCat;
                                    }
                                    foreach ($galleryCategories as $cat): ?>
                                        <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($curCat === $cat) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-12 mb-3">
                                <label class="font-weight-bold">Replace Photo <small class="text-muted">(Optional)</small></label>
                                <div class="custom-file">
                                    <input type="file" name="image" id="editGalleryFile" class="custom-file-input" accept="image/*">
                                    <label class="custom-file-label" for="editGalleryFile">Choose new image...</label>
                                </div>
                            </div>
                            <div class="col-12 upload-progress-anchor"></div>
                            <div class="col-12 mt-2">
                                <button type="submit" class="btn btn-gold px-4 py-2"><i class="fas fa-save mr-2"></i> Save Changes</button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div></section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var input = document.getElementById('editGalleryFile');
    if (input) {
        input.addEventListener('change', function(e) {
            if (e.target.files.length > 0) {
                input.nextElementSibling.textContent = e.target.files[0].name;
            }
        });
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>
