<?php
require_once 'includes/header.php';

if (!isAdminLoggedIn()) {
    redirect('login.php');
}

$successMessage = '';
$errorMessage = '';

if (isset($_SESSION['flash_success'])) {
    $successMessage = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

// 1. Ensure festival_management table exists
if ($db) {
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS festival_management (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            role VARCHAR(255) NOT NULL,
            photo VARCHAR(255) DEFAULT NULL,
            display_order INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        // Auto-seed if empty
        $countStmt = $db->query("SELECT COUNT(*) FROM festival_management");
        if ($countStmt && (int)$countStmt->fetchColumn() === 0) {
            $seedMembers = [
                ['name' => getSetting('welcome_chairman_name', 'Sourav Chakraborty'), 'role' => getSetting('welcome_chairman_label', 'Festival Chairman'), 'order' => 1],
                ['name' => getSetting('welcome_director_name', 'Raju Biswas'), 'role' => getSetting('welcome_director_label', 'Festival Director'), 'order' => 2],
                ['name' => getSetting('welcome_advisor_name', 'Dr. Amit Chaudhuri'), 'role' => getSetting('welcome_advisor_label', 'Chief Advisor'), 'order' => 3],
            ];
            $ins = $db->prepare("INSERT INTO festival_management (name, role, photo, display_order) VALUES (?, ?, ?, ?)");
            foreach ($seedMembers as $sm) {
                $ins->execute([$sm['name'], $sm['role'], '', $sm['order']]);
            }
        }
    } catch (Exception $e) {}
}

// 2. Handle Management Member Deletion
if (isset($_GET['delete_member'])) {
    $delId = (int)$_GET['delete_member'];
    if ($delId > 0 && $db) {
        try {
            $stmtDelPhoto = $db->prepare("SELECT photo FROM festival_management WHERE id = ?");
            $stmtDelPhoto->execute([$delId]);
            $row = $stmtDelPhoto->fetch();
            if ($row && !empty($row['photo'])) {
                $abs = __DIR__ . '/../' . $row['photo'];
                if (file_exists($abs)) {
                    @unlink($abs);
                }
            }
            $db->prepare("DELETE FROM festival_management WHERE id = ?")->execute([$delId]);
            $_SESSION['flash_success'] = "Management member deleted successfully.";
            redirect('welcome_settings.php#festival-management');
        } catch (Exception $e) {
            $errorMessage = "Error deleting member: " . $e->getMessage();
        }
    }
}

// 3. Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$db) {
        $errorMessage = "Database connection is not available. Please check database settings.";
    } else {
        try {
            $db->beginTransaction();

        // Prepare reusable statements for site_settings
        $stmtCheck = $db->prepare("SELECT COUNT(*) FROM site_settings WHERE setting_key = ?");
        $stmtUpdate = $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = ?");
        $stmtInsert = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_type, setting_label, setting_section) VALUES (?, ?, 'text', ?, 'Welcome')");

        // Save general text settings
        if (isset($_POST['settings']) && is_array($_POST['settings'])) {
            foreach ($_POST['settings'] as $key => $value) {
                $val = trim($value);
                $stmtCheck->execute([$key]);
                if ((int)$stmtCheck->fetchColumn() > 0) {
                    $stmtUpdate->execute([$val, $key]);
                } else {
                    $stmtInsert->execute([$key, $val, $key]);
                }

                // Sync Global submit_film_link with hero_cta_url_2 so all references match
                if ($key === 'submit_film_link') {
                    $stmtCheck->execute(['hero_cta_url_2']);
                    if ((int)$stmtCheck->fetchColumn() > 0) {
                        $stmtUpdate->execute([$val, 'hero_cta_url_2']);
                    } else {
                        $stmtInsert->execute(['hero_cta_url_2', $val, 'Hero CTA URL 2']);
                    }
                }
            }
        }

        // Save Dynamic "Why submit your film?" bullets
        if (isset($_POST['why_bullets']) && is_array($_POST['why_bullets'])) {
            $cleanBullets = [];
            foreach ($_POST['why_bullets'] as $b) {
                $t = trim($b);
                if (!empty($t)) {
                    $cleanBullets[] = $t;
                }
            }
            $bulletsJson = json_encode($cleanBullets, JSON_UNESCAPED_UNICODE);
            
            $stmtCheck->execute(['welcome_why_bullets']);
            if ((int)$stmtCheck->fetchColumn() > 0) {
                $stmtUpdate->execute([$bulletsJson, 'welcome_why_bullets']);
            } else {
                $stmtInsertWhy = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_type, setting_label, setting_section) VALUES ('welcome_why_bullets', ?, 'textarea', 'Why Submit Bullets JSON', 'Welcome')");
                $stmtInsertWhy->execute([$bulletsJson]);
            }

            // Sync legacy keys for backward compatibility
            for ($i = 1; $i <= 4; $i++) {
                $legVal = $cleanBullets[$i - 1] ?? '';
                $legacyKey = "welcome_bullet_$i";
                $stmtCheck->execute([$legacyKey]);
                if ((int)$stmtCheck->fetchColumn() > 0) {
                    $stmtUpdate->execute([$legVal, $legacyKey]);
                } else {
                    $stmtInsert->execute([$legacyKey, $legVal, "Bullet Point $i"]);
                }
            }
        }

        // Handle Image Uploads (Settings, Posters)
        if (isset($_FILES['images']) && is_array($_FILES['images']['tmp_name'])) {
            $uploadDir = __DIR__ . '/../assets/uploads/settings/';
            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            foreach ($_FILES['images']['tmp_name'] as $key => $tmpName) {
                if (!empty($tmpName) && $_FILES['images']['error'][$key] === UPLOAD_ERR_OK) {
                    $fileName = $_FILES['images']['name'][$key];
                    $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'ico'];

                    if (in_array($fileExt, $allowedExts)) {
                        $newFileName = $key . '_' . time() . '.' . $fileExt;
                        $targetPath = $uploadDir . $newFileName;

                        if (move_uploaded_file($tmpName, $targetPath)) {
                            $dbPath = 'assets/uploads/settings/' . $newFileName;
                            $stmtCheck->execute([$key]);
                            if ((int)$stmtCheck->fetchColumn() > 0) {
                                $stmtUpdate->execute([$dbPath, $key]);
                            } else {
                                $stmtInsert->execute([$key, $dbPath, $key]);
                            }
                        }
                    }
                }
            }
        }

        // Upload and update Existing Management Members
        $uploadMemberDir = __DIR__ . '/../assets/uploads/management/';
        if (!file_exists($uploadMemberDir)) {
            mkdir($uploadMemberDir, 0777, true);
        }

        if (isset($_POST['existing_members']) && is_array($_POST['existing_members'])) {
            $stmtUpMem = $db->prepare("UPDATE festival_management SET name = ?, role = ?, display_order = ? WHERE id = ?");
            $stmtUpPhoto = $db->prepare("UPDATE festival_management SET photo = ? WHERE id = ?");

            foreach ($_POST['existing_members'] as $mId => $mData) {
                $mId = (int)$mId;
                $mName = trim($mData['name'] ?? '');
                $mRole = trim($mData['role'] ?? '');
                $mOrder = (int)($mData['display_order'] ?? 0);

                if (!empty($mName)) {
                    $stmtUpMem->execute([$mName, $mRole, $mOrder, $mId]);

                    // Check photo upload
                    if (isset($_FILES['existing_member_photo']['tmp_name'][$mId]) && !empty($_FILES['existing_member_photo']['tmp_name'][$mId])) {
                        if ($_FILES['existing_member_photo']['error'][$mId] === UPLOAD_ERR_OK) {
                            $tmp = $_FILES['existing_member_photo']['tmp_name'][$mId];
                            $orig = $_FILES['existing_member_photo']['name'][$mId];
                            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
                            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
                                $newPhotoName = 'member_' . $mId . '_' . time() . '.' . $ext;
                                $target = $uploadMemberDir . $newPhotoName;
                                if (move_uploaded_file($tmp, $target)) {
                                    $stmtUpPhoto->execute(['assets/uploads/management/' . $newPhotoName, $mId]);
                                }
                            }
                        }
                    }
                }
            }
        }

        // Insert New Management Members
        if (isset($_POST['new_members']) && is_array($_POST['new_members'])) {
            $stmtInsMem = $db->prepare("INSERT INTO festival_management (name, role, photo, display_order) VALUES (?, ?, ?, ?)");

            foreach ($_POST['new_members'] as $idx => $mData) {
                $mName = trim($mData['name'] ?? '');
                $mRole = trim($mData['role'] ?? '');
                $mOrder = (int)($mData['display_order'] ?? 0);

                if (!empty($mName)) {
                    $photoPath = '';
                    if (isset($_FILES['new_member_photo']['tmp_name'][$idx]) && !empty($_FILES['new_member_photo']['tmp_name'][$idx])) {
                        if ($_FILES['new_member_photo']['error'][$idx] === UPLOAD_ERR_OK) {
                            $tmp = $_FILES['new_member_photo']['tmp_name'][$idx];
                            $orig = $_FILES['new_member_photo']['name'][$idx];
                            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
                            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
                                $newPhotoName = 'member_new_' . time() . '_' . $idx . '.' . $ext;
                                $target = $uploadMemberDir . $newPhotoName;
                                if (move_uploaded_file($tmp, $target)) {
                                    $photoPath = 'assets/uploads/management/' . $newPhotoName;
                                }
                            }
                        }
                    }

                    $stmtInsMem->execute([$mName, $mRole, $photoPath, $mOrder]);
                }
            }
        }

        $db->commit();
        $successMessage = "All Welcome section, Committee, and Submission settings saved successfully!";
        // Refresh site settings cache
        unset($site_settings_cache);
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $errorMessage = "Error saving settings: " . $e->getMessage();
    }
}
}

// 4. Load Current Data for Display
$existingMembers = [];
if ($db) {
    try {
        $stmtMem = $db->query("SELECT * FROM festival_management ORDER BY display_order ASC, id ASC");
        if ($stmtMem) {
            $existingMembers = $stmtMem->fetchAll();
        }
    } catch (Exception $e) {}
}

// Load bullet points
$whyBulletsJson = getSetting('welcome_why_bullets');
$whyBullets = [];
if (!empty($whyBulletsJson)) {
    $decoded = json_decode($whyBulletsJson, true);
    if (is_array($decoded) && !empty($decoded)) {
        $whyBullets = $decoded;
    }
}
if (empty($whyBullets)) {
    for ($i = 1; $i <= 4; $i++) {
        $b = getSetting("welcome_bullet_$i");
        if (!empty($b)) {
            $whyBullets[] = $b;
        }
    }
}
if (empty($whyBullets)) {
    $whyBullets = [
        'An internationally acclaimed platform celebrating independent cinema',
        'A vibrant hybrid ecosystem connecting filmmakers, cinephiles, and creators',
        'Diverse genres, formats, and storytelling styles encouraged',
        'A festival rooted in creativity, collaboration, and cultural exchange'
    ];
}
?>

<!-- Content Header -->
<div class="content-header">
  <div class="container-fluid">
    <div class="row mb-2">
      <div class="col-sm-6">
        <h1 class="m-0 text-dark"><i class="fas fa-home text-warning mr-2"></i>Welcome, Committee & Submission Settings</h1>
      </div>
      <div class="col-sm-6">
        <ol class="breadcrumb float-sm-right">
          <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
          <li class="breadcrumb-item active">Welcome Section</li>
        </ol>
      </div>
    </div>
  </div>
</div>

<!-- Main content -->
<section class="content mb-5">
  <div class="container-fluid">

    <?php if (!empty($successMessage)): ?>
        <div class="alert alert-success alert-dismissible shadow-sm">
            <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
            <i class="icon fas fa-check-circle"></i> <?php echo $successMessage; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($errorMessage)): ?>
        <div class="alert alert-danger alert-dismissible shadow-sm">
            <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
            <i class="icon fas fa-ban"></i> <?php echo $errorMessage; ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <!-- ================= CARD 1: GLOBAL SUBMIT YOUR FILM LINK ================= -->
        <div class="card card-outline card-danger shadow-sm mb-4">
            <div class="card-header bg-navy text-white d-flex align-items-center justify-content-between">
                <h5 class="card-title mb-0 font-weight-bold">
                    <i class="fas fa-link text-warning mr-2"></i> 1. Global "Submit Your Film" Hyperlink & CTA
                </h5>
                <span class="badge badge-warning text-dark font-weight-bold">Universal Link</span>
            </div>
            <div class="card-body">
                <div class="alert alert-info py-2 small mb-3">
                    <i class="fas fa-info-circle mr-1"></i>
                    <strong>Centralized Link Control:</strong> Changing the hyperlink here automatically updates <strong>every single</strong> "Submit Your Film" / "Submit Film" button across the entire website (Navbar, Homepage Welcome section CTA, and Footer).
                </div>
                <div class="row">
                    <div class="col-md-8">
                        <div class="form-group">
                            <label class="font-weight-bold text-dark">Submit Film Destination Hyperlink (URL)</label>
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text bg-light"><i class="fas fa-globe text-primary"></i></span>
                                </div>
                                <input type="url" name="settings[submit_film_link]" class="form-control" value="<?php echo htmlspecialchars(getSetting('submit_film_link', 'https://filmfreeway.com')); ?>" placeholder="https://filmfreeway.com/your-festival" required>
                                <div class="input-group-append">
                                    <a href="<?php echo htmlspecialchars(getSetting('submit_film_link', 'https://filmfreeway.com')); ?>" target="_blank" class="btn btn-outline-secondary" title="Test destination URL in a new tab">
                                        <i class="fas fa-external-link-alt mr-1"></i> Test
                                    </a>
                                </div>
                            </div>
                            <small class="text-muted">Enter the complete web address starting with https:// (e.g. FilmFreeway, Google Form, or custom submission URL).</small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label class="font-weight-bold text-dark">Button Display Text</label>
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text bg-light"><i class="fas fa-tag text-danger"></i></span>
                                </div>
                                <input type="text" name="settings[submit_film_text]" class="form-control" value="<?php echo htmlspecialchars(getSetting('submit_film_text', 'SUBMIT YOUR FILM')); ?>" placeholder="SUBMIT YOUR FILM">
                            </div>
                            <small class="text-muted">Button label shown across the website.</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ================= CARD 2: FESTIVAL MANAGEMENT TEAM ================= -->
        <div class="card card-outline card-primary shadow-sm mb-4" id="festival-management">
            <div class="card-header bg-navy text-white d-flex align-items-center justify-content-between">
                <h5 class="card-title mb-0 font-weight-bold">
                    <i class="fas fa-users-cog text-warning mr-2"></i> 2. Festival Management Team (Dynamic Members with Photos)
                </h5>
                <span class="badge badge-light px-2 py-1"><span id="members-count"><?php echo count($existingMembers); ?></span> Member(s)</span>
            </div>
            <div class="card-body">
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="form-group mb-0">
                            <label class="font-weight-bold text-dark">Management Box Title</label>
                            <input type="text" name="settings[welcome_committee_title]" class="form-control" value="<?php echo htmlspecialchars(getSetting('welcome_committee_title', 'FESTIVAL MANAGEMENT')); ?>" placeholder="FESTIVAL MANAGEMENT">
                            <small class="text-muted">Header displayed above the team list on the homepage.</small>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
                    <h6 class="font-weight-bold text-dark mb-0">
                        <i class="fas fa-id-badge text-danger mr-1"></i> Management Members List
                    </h6>
                    <small class="text-muted">Add multiple team members, upload their photos, and designate their roles.</small>
                </div>

                <!-- Existing Members List -->
                <div id="members-list-wrapper">
                    <?php if (!empty($existingMembers)): ?>
                        <?php foreach ($existingMembers as $mem): 
                            $photoPath = !empty($mem['photo']) ? htmlspecialchars($mem['photo']) : '';
                            $hasPhoto = (!empty($photoPath) && file_exists(__DIR__ . '/../' . $photoPath));
                        ?>
                        <div class="card bg-light border mb-3 member-card-item">
                            <div class="card-body p-3">
                                <div class="row align-items-center">
                                    <!-- Photo Preview & Upload -->
                                    <div class="col-auto text-center">
                                        <div class="member-photo-preview rounded-circle border border-2 border-secondary bg-white d-flex align-items-center justify-content-center overflow-hidden shadow-sm" style="width: 65px; height: 65px;">
                                            <?php if ($hasPhoto): ?>
                                                <img src="../<?php echo $photoPath; ?>" class="img-fluid" style="width: 100%; height: 100%; object-fit: cover;" alt="<?php echo htmlspecialchars($mem['name']); ?>">
                                            <?php else: ?>
                                                <i class="fas fa-user-tie text-muted fa-2x"></i>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="col-md-3 col-sm-6 mb-2 mb-md-0">
                                        <label class="small font-weight-bold text-muted mb-1">Full Name</label>
                                        <input type="text" name="existing_members[<?php echo $mem['id']; ?>][name]" class="form-control" value="<?php echo htmlspecialchars($mem['name']); ?>" placeholder="e.g. Sourav Chakraborty" required>
                                    </div>

                                    <div class="col-md-3 col-sm-6 mb-2 mb-md-0">
                                        <label class="small font-weight-bold text-muted mb-1">Designation / Role</label>
                                        <input type="text" name="existing_members[<?php echo $mem['id']; ?>][role]" class="form-control" value="<?php echo htmlspecialchars($mem['role']); ?>" placeholder="e.g. Festival Chairman" required>
                                    </div>

                                    <div class="col-md-3 col-sm-6 mb-2 mb-md-0">
                                        <label class="small font-weight-bold text-muted mb-1">Upload / Change Photo</label>
                                        <div class="custom-file">
                                            <input type="file" name="existing_member_photo[<?php echo $mem['id']; ?>]" class="custom-file-input" id="photo_<?php echo $mem['id']; ?>" accept="image/*">
                                            <label class="custom-file-label text-truncate" for="photo_<?php echo $mem['id']; ?>">Choose image...</label>
                                        </div>
                                    </div>

                                    <div class="col-auto text-right ml-auto pt-2 pt-md-0">
                                        <input type="hidden" name="existing_members[<?php echo $mem['id']; ?>][display_order]" value="<?php echo (int)$mem['display_order']; ?>">
                                        <a href="welcome_settings.php?delete_member=<?php echo $mem['id']; ?>" class="btn btn-outline-danger btn-sm" onclick="return confirm('Are you sure you want to remove <?php echo htmlspecialchars(addslashes($mem['name'])); ?> from Festival Management?');" title="Delete Member">
                                            <i class="fas fa-trash-alt mr-1"></i> Remove
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Container for dynamically added members -->
                <div id="new-members-container"></div>

                <!-- + Add Member Button -->
                <div class="mt-3">
                    <button type="button" id="btn-add-member" class="btn btn-success font-weight-bold shadow-sm">
                        <i class="fas fa-plus-circle mr-1"></i> Add Member (+)
                    </button>
                    <small class="text-muted ml-2">Click to add another management committee member with name, role, and photo.</small>
                </div>
            </div>
        </div>

        <!-- ================= CARD 3: "WHY SUBMIT YOUR FILM?" SECTION ================= -->
        <div class="card card-outline card-warning shadow-sm mb-4">
            <div class="card-header bg-navy text-white d-flex align-items-center justify-content-between">
                <h5 class="card-title mb-0 font-weight-bold">
                    <i class="fas fa-list-ul text-warning mr-2"></i> 3. "Why submit your film?" Section (Fully Editable)
                </h5>
                <span class="badge badge-warning text-dark font-weight-bold">Fully Customizable</span>
            </div>
            <div class="card-body">
                <div class="row mb-3">
                    <div class="col-md-8">
                        <div class="form-group">
                            <label class="font-weight-bold text-dark">Section Heading</label>
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text bg-light"><i class="fas fa-heading text-danger"></i></span>
                                </div>
                                <input type="text" name="settings[welcome_why_title]" class="form-control" value="<?php echo htmlspecialchars(getSetting('welcome_why_title', 'Why submit your film?')); ?>" placeholder="Why submit your film?" required>
                            </div>
                            <small class="text-muted">The main title displayed above the submission bullet points on the homepage.</small>
                        </div>
                    </div>
                </div>

                <label class="font-weight-bold text-dark d-block mb-2">Bullet Points & Highlights (Reasons to Submit)</label>
                <div id="why-bullets-container">
                    <?php foreach ($whyBullets as $idx => $bullet): ?>
                        <div class="input-group mb-2 why-bullet-row">
                            <div class="input-group-prepend">
                                <span class="input-group-text bg-light text-danger"><i class="fas fa-check-circle"></i></span>
                            </div>
                            <input type="text" name="why_bullets[]" class="form-control" value="<?php echo htmlspecialchars($bullet); ?>" placeholder="Enter reason / bullet point" required>
                            <div class="input-group-append">
                                <button type="button" class="btn btn-outline-danger btn-remove-bullet" title="Remove point">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="mt-2">
                    <button type="button" id="btn-add-bullet" class="btn btn-outline-primary btn-sm font-weight-bold">
                        <i class="fas fa-plus mr-1"></i> Add Another Option / Point (+)
                    </button>
                    <small class="text-muted ml-2">You can add, edit, or remove as many bullet points as you wish.</small>
                </div>
            </div>
        </div>

        <!-- ================= CARD 4: WELCOME TEXT & POSTER ================= -->
        <div class="card card-outline card-secondary shadow-sm mb-4">
            <div class="card-header bg-navy text-white d-flex align-items-center justify-content-between">
                <h5 class="card-title mb-0 font-weight-bold">
                    <i class="fas fa-film text-warning mr-2"></i> 4. Welcome Banner, Description & Poster Card
                </h5>
                <span class="badge badge-light">Main Welcome Content</span>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="font-weight-bold">Tagline</label>
                            <input type="text" name="settings[welcome_tag]" class="form-control" value="<?php echo htmlspecialchars(getSetting('welcome_tag', 'Welcome to')); ?>">
                            <small class="text-muted">Small intro tag (e.g. "Welcome to")</small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="font-weight-bold">Top Banner Main Title</label>
                            <input type="text" name="settings[welcome_title]" class="form-control" value="<?php echo htmlspecialchars(getSetting('welcome_title', 'THE INTERNATIONAL INDO-BANGLA FILM FESTIVAL | IBIFF INDIA')); ?>">
                            <small class="text-muted">Top banner header text</small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="font-weight-bold">Large Main Heading</label>
                            <input type="text" name="settings[welcome_title_large]" class="form-control" value="<?php echo htmlspecialchars(getSetting('welcome_title_large', 'CELEBRATING CROSS-BORDER CINEMA')); ?>">
                            <small class="text-muted">Large serif heading inside the welcome column</small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="font-weight-bold">Edition Subheading</label>
                            <input type="text" name="settings[welcome_subheading]" class="form-control" value="<?php echo htmlspecialchars(getSetting('welcome_subheading', '8th International Indo-Bangla Film Festival (IBIFF) 2026!')); ?>">
                            <small class="text-muted">Red subtitle under the large heading</small>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label class="font-weight-bold">Welcome Description Text</label>
                            <textarea name="settings[welcome_text]" class="form-control" rows="4"><?php echo htmlspecialchars(getSetting('welcome_text')); ?></textarea>
                            <small class="text-muted">Main narrative paragraph welcoming filmmakers and visitors.</small>
                        </div>
                    </div>
                </div>

                <hr class="my-4">

                <h6 class="font-weight-bold text-dark mb-3"><i class="fas fa-image text-danger mr-1"></i> Right Column: Poster Card & Stats</h6>
                <div class="row align-items-center">
                    <div class="col-md-4 text-center mb-3 mb-md-0">
                        <div class="border rounded p-2 bg-light shadow-xs d-inline-block">
                            <?php 
                            $posterImg = getSetting('welcome_poster_image', 'assets/images/poster1.jpg');
                            ?>
                            <img src="../<?php echo htmlspecialchars($posterImg); ?>" class="img-fluid rounded" style="max-height: 220px;" alt="Poster Preview">
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="form-group">
                            <label class="font-weight-bold">Poster Title</label>
                            <input type="text" name="settings[welcome_poster_title]" class="form-control" value="<?php echo htmlspecialchars(getSetting('welcome_poster_title', 'IBIFF 2026 EDITION')); ?>">
                        </div>
                        <div class="form-group">
                            <label class="font-weight-bold">Upload New Poster Image</label>
                            <div class="custom-file">
                                <input type="file" name="images[welcome_poster_image]" class="custom-file-input" id="poster_file" accept="image/*">
                                <label class="custom-file-label" for="poster_file">Choose file...</label>
                            </div>
                            <small class="text-muted">Allowed formats: JPG, PNG, WEBP. Recommended vertical ratio.</small>
                        </div>
                        <div class="row">
                            <div class="col-6">
                                <div class="form-group mb-0">
                                    <label class="small font-weight-bold">Stat 1 Value & Label</label>
                                    <input type="text" name="settings[welcome_stat_1_val]" class="form-control mb-1" value="<?php echo htmlspecialchars(getSetting('welcome_stat_1_val', '50+')); ?>" placeholder="50+">
                                    <input type="text" name="settings[welcome_stat_1_lbl]" class="form-control" value="<?php echo htmlspecialchars(getSetting('welcome_stat_1_lbl', 'Categories')); ?>" placeholder="Categories">
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="form-group mb-0">
                                    <label class="small font-weight-bold">Stat 2 Value & Label</label>
                                    <input type="text" name="settings[welcome_stat_2_val]" class="form-control mb-1" value="<?php echo htmlspecialchars(getSetting('welcome_stat_2_val', '200+')); ?>" placeholder="200+">
                                    <input type="text" name="settings[welcome_stat_2_lbl]" class="form-control" value="<?php echo htmlspecialchars(getSetting('welcome_stat_2_lbl', 'Selections')); ?>" placeholder="Selections">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Sticky / Prominent Save Bar -->
            <div class="card-footer bg-white border-top py-3 d-flex justify-content-between align-items-center">
                <span class="text-muted"><i class="fas fa-check-double text-success mr-1"></i> Changes will immediately take effect across the live website.</span>
                <button type="submit" class="btn btn-gold btn-lg px-5 font-weight-bold shadow">
                    <i class="fas fa-save mr-2"></i> Save All Changes
                </button>
            </div>
        </div>

    </form>

  </div>
</section>

<?php require_once 'includes/footer.php'; ?>

<script>
$(function () {
    // Custom file input filename display
    $(document).on('change', '.custom-file-input', function(){
        var fileName = $(this).val().split('\\').pop();
        if(fileName) {
            $(this).next('.custom-file-label').addClass("selected").html(fileName);
        }
    });

    // Dynamic "+ Add Member" logic
    var newMemberIdx = 0;
    $('#btn-add-member').on('click', function() {
        newMemberIdx++;
        var memberHtml = `
            <div class="card bg-white border border-success mb-3 member-card-item shadow-xs" id="new-member-row-${newMemberIdx}">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge badge-success px-2 py-1"><i class="fas fa-user-plus mr-1"></i> New Member</span>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-remove-new-member" data-target="#new-member-row-${newMemberIdx}">
                            <i class="fas fa-times mr-1"></i> Remove
                        </button>
                    </div>
                    <div class="row align-items-center">
                        <div class="col-auto text-center">
                            <div class="rounded-circle border border-2 border-success bg-light d-flex align-items-center justify-content-center text-success" style="width: 65px; height: 65px;">
                                <i class="fas fa-user fa-2x"></i>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 mb-2 mb-md-0">
                            <label class="small font-weight-bold text-muted mb-1">Full Name *</label>
                            <input type="text" name="new_members[${newMemberIdx}][name]" class="form-control" placeholder="e.g. Jane Doe" required>
                        </div>
                        <div class="col-md-3 col-sm-6 mb-2 mb-md-0">
                            <label class="small font-weight-bold text-muted mb-1">Designation / Role *</label>
                            <input type="text" name="new_members[${newMemberIdx}][role]" class="form-control" placeholder="e.g. Festival Programmer" required>
                        </div>
                        <div class="col-md-4 col-sm-12">
                            <label class="small font-weight-bold text-muted mb-1">Photo (Optional)</label>
                            <div class="custom-file">
                                <input type="file" name="new_member_photo[${newMemberIdx}]" class="custom-file-input" id="new_photo_${newMemberIdx}" accept="image/*">
                                <label class="custom-file-label text-truncate" for="new_photo_${newMemberIdx}">Choose image...</label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
        $('#new-members-container').append(memberHtml);
    });

    $(document).on('click', '.btn-remove-new-member', function() {
        var target = $(this).data('target');
        $(target).remove();
    });

    // Dynamic "+ Add Bullet" logic for "Why submit your film?"
    $('#btn-add-bullet').on('click', function() {
        var bulletHtml = `
            <div class="input-group mb-2 why-bullet-row">
                <div class="input-group-prepend">
                    <span class="input-group-text bg-light text-danger"><i class="fas fa-check-circle"></i></span>
                </div>
                <input type="text" name="why_bullets[]" class="form-control" placeholder="Enter reason / bullet point" required>
                <div class="input-group-append">
                    <button type="button" class="btn btn-outline-danger btn-remove-bullet" title="Remove point">
                        <i class="fas fa-trash-alt"></i>
                    </button>
                </div>
            </div>
        `;
        $('#why-bullets-container').append(bulletHtml);
    });

    $(document).on('click', '.btn-remove-bullet', function() {
        if ($('.why-bullet-row').length > 1) {
            $(this).closest('.why-bullet-row').remove();
        } else {
            alert('At least one bullet point should remain.');
        }
    });
});
</script>
