<?php
require_once 'includes/header.php';

if ($db) {
    ensureEditionsSchema($db);
}

$success = getFlash('success') ?? '';
$error = '';

// Handle Delete
if (isset($_GET['delete']) && $db) {
    $id = intval($_GET['delete']);
    $stmtDel = $db->prepare("DELETE FROM editions WHERE id = ?");
    if ($stmtDel->execute([$id])) {
        setFlash('success', 'Edition deleted.');
        redirect('editions.php');
    }
}

// Handle Toggle Active
if (isset($_GET['toggle']) && $db) {
    $id = intval($_GET['toggle']);
    $stmtTog = $db->prepare("UPDATE editions SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?");
    $stmtTog->execute([$id]);
    setFlash('success', 'Edition status updated.');
    redirect('editions.php');
}

// Handle Add / Edit Submit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $db) {
    $editId = isset($_POST['edit_id']) ? intval($_POST['edit_id']) : 0;
    $year = normalizeYear($_POST['year'] ?? 0);
    $title = sanitize($_POST['title'] ?? '');
    $subtitle = sanitize($_POST['subtitle'] ?? '');
    $dates_text = sanitize($_POST['dates_text'] ?? '');
    $venue_text = sanitize($_POST['venue_text'] ?? '');
    $is_active = !empty($_POST['is_active']) ? 1 : 0;

    if (!isValidEditionYear($year) || empty($title)) {
        $error = "Valid edition year and title are required.";
    } else {
        try {
            if ($editId > 0) {
                $stmt = $db->prepare("UPDATE editions SET year = ?, title = ?, subtitle = ?, dates_text = ?, venue_text = ?, is_active = ? WHERE id = ?");
                $stmt->execute([$year, $title, $subtitle, $dates_text, $venue_text, $is_active, $editId]);
                setFlash('success', "Edition {$year} updated.");
                redirect('editions.php');
            } else {
                $stmt = $db->prepare("INSERT INTO editions (year, title, subtitle, dates_text, venue_text, is_active) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE title = VALUES(title), subtitle = VALUES(subtitle), dates_text = VALUES(dates_text), venue_text = VALUES(venue_text), is_active = VALUES(is_active)");
                $stmt->execute([$year, $title, $subtitle, $dates_text, $venue_text, $is_active]);
                setFlash('success', "Edition {$year} saved.");
                redirect('editions.php');
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

$editing = null;
if (isset($_GET['edit']) && $db) {
    $stmt = $db->prepare("SELECT * FROM editions WHERE id = ?");
    $stmt->execute([intval($_GET['edit'])]);
    $editing = $stmt->fetch();
}

$editions = [];
if ($db) {
    $editions = $db->query("SELECT * FROM editions ORDER BY year DESC")->fetchAll();
}
?>

<div class="content-header">
  <div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <div>
            <h1 class="m-0 text-dark font-weight-bold"><i class="fas fa-award text-warning mr-2"></i>Festival Editions Manager</h1>
            <small class="text-muted">Manage festival years, edition titles, dates, and venues shown across Films and Gallery.</small>
        </div>
    </div>
  </div>
</div>

<section class="content"><div class="container-fluid">
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <i class="fas fa-check-circle mr-1"></i> <?php echo htmlspecialchars($success); ?>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="row">
        <div class="col-lg-4 mb-4">
            <div class="card card-dark shadow-sm">
                <div class="card-header">
                    <h3 class="card-title"><?php echo $editing ? 'Edit Edition' : 'Add / Update Edition'; ?></h3>
                </div>
                <form method="POST">
                    <div class="card-body">
                        <?php if ($editing): ?>
                            <input type="hidden" name="edit_id" value="<?php echo $editing['id']; ?>">
                        <?php endif; ?>
                        <div class="form-group">
                            <label>Edition Year <span class="text-danger">*</span></label>
                            <input type="number" name="year" class="form-control" value="<?php echo htmlspecialchars($editing['year'] ?? date('Y')); ?>" placeholder="e.g. 2026" required>
                        </div>
                        <div class="form-group">
                            <label>Edition Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($editing['title'] ?? ''); ?>" placeholder="e.g. 8th IBIFF Edition" required>
                        </div>
                        <div class="form-group">
                            <label>Subtitle / Theme</label>
                            <input type="text" name="subtitle" class="form-control" value="<?php echo htmlspecialchars($editing['subtitle'] ?? ''); ?>" placeholder="e.g. Celebrating Cross-Border Cinema">
                        </div>
                        <div class="form-group">
                            <label>Festival Dates</label>
                            <input type="text" name="dates_text" class="form-control" value="<?php echo htmlspecialchars($editing['dates_text'] ?? ''); ?>" placeholder="e.g. 18th – 24th Jan, 2026">
                        </div>
                        <div class="form-group">
                            <label>Primary Venue</label>
                            <input type="text" name="venue_text" class="form-control" value="<?php echo htmlspecialchars($editing['venue_text'] ?? ''); ?>" placeholder="e.g. Kolkata, India">
                        </div>
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="activeEdition" name="is_active" value="1" <?php echo (!$editing || !empty($editing['is_active'])) ? 'checked' : ''; ?>>
                            <label class="custom-control-label" for="activeEdition">Visible on Website</label>
                        </div>
                    </div>
                    <div class="card-footer bg-white d-flex justify-content-between">
                        <?php if ($editing): ?>
                            <a href="editions.php" class="btn btn-default">Cancel</a>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-gold ml-auto"><i class="fas fa-save mr-1"></i> Save Edition</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white">
                    <h3 class="card-title font-weight-bold">Configured Editions</h3>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th>Year</th>
                                    <th>Edition Title</th>
                                    <th>Dates &amp; Venue</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($editions)): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-4">No custom editions configured yet. Add one on the left (e.g. 2026).</td></tr>
                                <?php else: foreach ($editions as $ed): ?>
                                    <tr>
                                        <td><span class="badge badge-dark px-2 py-1"><?php echo $ed['year']; ?></span></td>
                                        <td>
                                            <div class="font-weight-bold"><?php echo htmlspecialchars($ed['title']); ?></div>
                                            <?php if (!empty($ed['subtitle'])): ?>
                                                <small class="text-muted"><?php echo htmlspecialchars($ed['subtitle']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <small class="d-block"><?php echo htmlspecialchars($ed['dates_text'] ?: '—'); ?></small>
                                            <small class="text-muted"><?php echo htmlspecialchars($ed['venue_text'] ?: ''); ?></small>
                                        </td>
                                        <td>
                                            <a href="editions.php?toggle=<?php echo $ed['id']; ?>" class="badge <?php echo !empty($ed['is_active']) ? 'badge-success' : 'badge-secondary'; ?>">
                                                <?php echo !empty($ed['is_active']) ? 'Active' : 'Hidden'; ?>
                                            </a>
                                        </td>
                                        <td>
                                            <a href="editions.php?edit=<?php echo $ed['id']; ?>" class="btn btn-xs btn-outline-primary"><i class="fas fa-edit"></i></a>
                                            <a href="editions.php?delete=<?php echo $ed['id']; ?>" class="btn btn-xs btn-outline-danger" onclick="return confirm('Delete this edition?');"><i class="fas fa-trash"></i></a>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div></section>
<?php require_once 'includes/footer.php'; ?>
