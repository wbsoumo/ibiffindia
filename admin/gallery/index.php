<?php 
require_once '../includes/header.php';

if ($db) {
    ensureGallerySchema($db);
}

$filterYear = isset($_GET['year']) && $_GET['year'] !== '' ? normalizeYear($_GET['year']) : 0;
$filterCategory = isset($_GET['category']) ? sanitize($_GET['category']) : '';
$searchQuery = isset($_GET['q']) ? trim($_GET['q']) : '';

$gallery = [];
$availableYears = [];
$availableCategories = [];

if ($db) {
    $availableYears = $db->query("SELECT DISTINCT year FROM gallery WHERE year > 0 ORDER BY year DESC")->fetchAll(PDO::FETCH_COLUMN);
    $availableCategories = $db->query("SELECT DISTINCT COALESCE(NULLIF(category, ''), 'General') AS cat FROM gallery ORDER BY cat ASC")->fetchAll(PDO::FETCH_COLUMN);

    $where = [];
    $params = [];
    if ($filterYear > 0) {
        $where[] = "year = ?";
        $params[] = $filterYear;
    }
    if ($filterCategory !== '') {
        $where[] = "COALESCE(NULLIF(category, ''), 'General') = ?";
        $params[] = $filterCategory;
    }
    if ($searchQuery !== '') {
        $where[] = "title LIKE ?";
        $params[] = '%' . $searchQuery . '%';
    }

    $sql = "SELECT * FROM gallery";
    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    $sql .= " ORDER BY year DESC, uploaded_at DESC";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $gallery = $stmt->fetchAll();
}
?>

<div class="content-header">
  <div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
        <div>
            <h1 class="m-0 text-dark font-weight-bold"><i class="fas fa-images text-warning mr-2"></i>Manage Gallery</h1>
            <small class="text-muted">Showing <?php echo count($gallery); ?> photo(s)</small>
        </div>
        <a href="add.php" class="btn btn-gold"><i class="fas fa-upload mr-2"></i> Upload Photos</a>
    </div>
  </div>
</div>

<section class="content"><div class="container-fluid">
    <?php if($msg = getFlash('success')): ?>
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <i class="fas fa-check-circle mr-1"></i> <?php echo htmlspecialchars($msg); ?>
        </div>
    <?php endif; ?>

    <!-- Filter Bar -->
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row align-items-end">
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1">Edition Year</label>
                    <select name="year" class="form-control form-control-sm">
                        <option value="">All Years</option>
                        <?php foreach ($availableYears as $yr): ?>
                            <option value="<?php echo $yr; ?>" <?php echo ($filterYear == $yr) ? 'selected' : ''; ?>><?php echo $yr; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1">Category</label>
                    <select name="category" class="form-control form-control-sm">
                        <option value="">All Categories</option>
                        <?php foreach ($availableCategories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($filterCategory === $cat) ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1">Search Caption</label>
                    <input type="text" name="q" class="form-control form-control-sm" value="<?php echo htmlspecialchars($searchQuery); ?>" placeholder="Search photo title...">
                </div>
                <div class="col-md-2 d-flex">
                    <button type="submit" class="btn btn-dark btn-sm mr-1 flex-grow-1"><i class="fas fa-filter mr-1"></i> Filter</button>
                    <a href="index.php" class="btn btn-outline-secondary btn-sm" title="Reset"><i class="fas fa-undo"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0 p-4">
        <div class="row">
            <?php if(empty($gallery)): ?>
                <div class="col-12 text-center text-muted py-5">
                    <i class="fas fa-images fa-3x mb-3 opacity-50"></i>
                    <p class="mb-2">No photos found matching your filter.</p>
                    <a href="add.php" class="btn btn-gold btn-sm">Upload First Photo</a>
                </div>
            <?php else: foreach($gallery as $img): ?>
                <div class="col-sm-6 col-md-4 col-lg-3 mb-4">
                    <div class="card bg-dark text-white border-0 h-100 shadow-sm overflow-hidden">
                        <div class="position-relative">
                            <img src="<?php echo strpos($img['image'], 'http') === 0 ? htmlspecialchars($img['image']) : '../../assets/uploads/gallery/' . htmlspecialchars($img['image']); ?>" 
                                 class="card-img-top" style="height: 170px; object-fit: cover;" 
                                 onerror="this.src='../../assets/images/hero-bg.png'">
                            <span class="badge badge-warning position-absolute" style="top: 8px; left: 8px;"><?php echo htmlspecialchars($img['year']); ?></span>
                            <span class="badge badge-dark position-absolute" style="top: 8px; right: 8px; opacity: 0.9;"><?php echo htmlspecialchars(!empty($img['category']) ? $img['category'] : 'General'); ?></span>
                        </div>
                        <div class="card-body p-3 d-flex flex-column justify-content-between">
                            <h6 class="card-title text-truncate mb-2" title="<?php echo htmlspecialchars($img['title']); ?>">
                                <?php echo htmlspecialchars($img['title']); ?>
                            </h6>
                            <div class="d-flex justify-content-between align-items-center pt-2 border-top border-secondary">
                                <small class="text-muted"><?php echo !empty($img['uploaded_at']) ? date('d M Y', strtotime($img['uploaded_at'])) : ''; ?></small>
                                <div>
                                    <a href="edit.php?id=<?php echo $img['id']; ?>" class="btn btn-xs btn-outline-warning mr-1" title="Edit"><i class="fas fa-edit"></i></a>
                                    <a href="delete.php?id=<?php echo $img['id']; ?>" class="btn btn-xs btn-danger" onclick="return confirm('Are you sure you want to delete this photo?');" title="Delete"><i class="fas fa-trash"></i></a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div></section>
<?php require_once '../includes/footer.php'; ?>
