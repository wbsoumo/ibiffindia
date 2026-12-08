<?php 
require_once '../includes/header.php';

if ($db) {
    ensureGallerySchema($db);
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
    $titleInput = sanitize($_POST['title'] ?? '');
    $year = normalizeYear($_POST['year'] ?? 0);
    $category = sanitize($_POST['category'] ?? 'General');
    if (empty($category)) {
        $category = 'General';
    }

    if (!isValidEditionYear($year)) {
        $error = "Please enter a valid edition year (e.g. " . date('Y') . ").";
    } else {
        $uploadDir = __DIR__ . '/../../assets/uploads/gallery/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        // Normalize uploaded files list (supports both images[] bulk and legacy single image)
        $filesToProcess = [];
        if (isset($_FILES['images']) && is_array($_FILES['images']['name'])) {
            foreach ($_FILES['images']['name'] as $idx => $name) {
                if (!empty($name) || $_FILES['images']['error'][$idx] !== UPLOAD_ERR_NO_FILE) {
                    $filesToProcess[] = [
                        'name' => $name,
                        'tmp_name' => $_FILES['images']['tmp_name'][$idx],
                        'error' => $_FILES['images']['error'][$idx],
                    ];
                }
            }
        } elseif (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $filesToProcess[] = $_FILES['image'];
        }

        if (empty($filesToProcess)) {
            $error = "Please select at least one image file to upload.";
        } else {
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            $uploadedCount = 0;
            $uploadErrors = [];

            if ($db) {
                $stmt = $db->prepare("INSERT INTO gallery (title, year, category, image) VALUES (?, ?, ?, ?)");
                foreach ($filesToProcess as $idx => $file) {
                    if ($file['error'] !== UPLOAD_ERR_OK) {
                        $uploadErrors[] = htmlspecialchars($file['name']) . " (upload error code " . $file['error'] . ")";
                        continue;
                    }
                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowedExts, true)) {
                        $uploadErrors[] = htmlspecialchars($file['name']) . " (unsupported format)";
                        continue;
                    }

                    $newFileName = 'gallery_' . time() . '_' . uniqid() . '.' . $ext;
                    $uploadFilePath = $uploadDir . $newFileName;

                    if (move_uploaded_file($file['tmp_name'], $uploadFilePath)) {
                        if (!empty($titleInput)) {
                            $photoTitle = count($filesToProcess) > 1 ? ($titleInput . ' #' . ($idx + 1)) : $titleInput;
                        } else {
                            $base = pathinfo($file['name'], PATHINFO_FILENAME);
                            $photoTitle = ucwords(trim(preg_replace('/[-_]+/', ' ', $base))) ?: ('Festival Moment ' . ($idx + 1));
                        }

                        try {
                            if ($stmt->execute([$photoTitle, $year, $category, $newFileName])) {
                                $uploadedCount++;
                            }
                        } catch (PDOException $e) {
                            $uploadErrors[] = "DB error: " . $e->getMessage();
                        }
                    } else {
                        $uploadErrors[] = "Failed to save " . htmlspecialchars($file['name']);
                    }
                }
            }

            if ($uploadedCount > 0) {
                $msg = $uploadedCount . ($uploadedCount === 1 ? ' photo' : ' photos') . " uploaded successfully to {$year} ({$category}).";
                if (!empty($uploadErrors)) {
                    $msg .= " Skipped: " . implode(', ', $uploadErrors);
                }
                respondFormSuccess($isAjax, 'index.php', $msg);
            } else {
                $error = "Failed to upload photos: " . (!empty($uploadErrors) ? implode(' | ', $uploadErrors) : 'Unknown error.');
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
        <div>
            <h1 class="m-0 text-dark font-weight-bold"><i class="fas fa-images text-warning mr-2"></i>Upload Gallery Photos</h1>
            <small class="text-muted">Upload one or multiple photos at once with real-time upload progress.</small>
        </div>
        <a href="index.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-2"></i> Back to Gallery</a>
    </div>
  </div>
</div>

<section class="content"><div class="container-fluid">
    <?php if($error): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-triangle mr-2"></i><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="card shadow-sm border-0">
        <div class="card-body p-4">
            <form method="POST" enctype="multipart/form-data" data-upload-progress="true">
                <div class="row">
                    <div class="col-md-5 mb-3">
                        <label class="font-weight-bold">Photo Title / Caption <small class="text-muted font-weight-normal">(optional for bulk)</small></label>
                        <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>" placeholder="e.g. Award Ceremony (auto-uses filename if blank)">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="font-weight-bold">Edition Year <span class="text-danger">*</span></label>
                        <input type="number" name="year" class="form-control" value="<?php echo htmlspecialchars($_POST['year'] ?? date('Y')); ?>" placeholder="e.g. <?php echo date('Y'); ?>" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="font-weight-bold">Category</label>
                        <select name="category" class="form-control">
                            <?php foreach ($galleryCategories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo (($_POST['category'] ?? 'General') === $cat) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 mb-3">
                        <label class="font-weight-bold">Select Photo(s) <span class="text-danger">*</span></label>
                        <div class="custom-file">
                            <input type="file" name="images[]" id="galleryImagesInput" class="custom-file-input" accept="image/*" multiple required>
                            <label class="custom-file-label" for="galleryImagesInput">Choose one or multiple photos...</label>
                        </div>
                        <small class="text-muted d-block mt-1">Supports JPG, PNG, WEBP, GIF. You can select multiple files at once for bulk upload.</small>
                    </div>

                    <!-- Live Preview Grid -->
                    <div class="col-12 mb-3 d-none" id="galleryPreviewWrapper">
                        <label class="font-weight-bold text-muted small text-uppercase">Selected Photos Preview (<span id="selectedCount">0</span>)</label>
                        <div class="row" id="galleryPreviewGrid"></div>
                    </div>

                    <div class="col-12 upload-progress-anchor"></div>

                    <div class="col-12 mt-2">
                        <button type="submit" class="btn btn-gold px-4 py-2"><i class="fas fa-cloud-upload-alt mr-2"></i> Upload Photo(s)</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div></section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var input = document.getElementById('galleryImagesInput');
    var wrapper = document.getElementById('galleryPreviewWrapper');
    var grid = document.getElementById('galleryPreviewGrid');
    var countEl = document.getElementById('selectedCount');
    if (!input) return;

    input.addEventListener('change', function(e) {
        var files = Array.from(e.target.files || []);
        var label = input.nextElementSibling;
        if (files.length === 0) {
            label.textContent = 'Choose one or multiple photos...';
            wrapper.classList.add('d-none');
            grid.innerHTML = '';
            return;
        }
        label.textContent = files.length === 1 ? files[0].name : files.length + ' photos selected';
        countEl.textContent = files.length;
        grid.innerHTML = '';
        wrapper.classList.remove('d-none');

        files.slice(0, 12).forEach(function(file) {
            var col = document.createElement('div');
            col.className = 'col-4 col-sm-3 col-md-2 mb-2';
            var reader = new FileReader();
            reader.onload = function(ev) {
                col.innerHTML = '<div class="border rounded p-1 bg-light text-center">' +
                    '<img src="' + ev.target.result + '" style="width:100%;height:70px;object-fit:cover;border-radius:3px;">' +
                    '<div class="small text-truncate mt-1" title="' + file.name + '">' + file.name + '</div>' +
                    '</div>';
            };
            reader.readAsDataURL(file);
            grid.appendChild(col);
        });
    });
});
</script>

<?php require_once '../includes/footer.php'; ?>
