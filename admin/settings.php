<?php
require_once 'includes/header.php';

if (!isAdminLoggedIn()) {
    redirect('login.php');
}

$successMessage = '';
$errorMessage = '';

// Handle Settings Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();

        // 1. Update text/textarea settings
        if (isset($_POST['settings']) && is_array($_POST['settings'])) {
            $stmtCheck = $db->prepare("SELECT COUNT(*) FROM site_settings WHERE setting_key = ?");
            $stmtUpdate = $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = ?");
            $stmtInsert = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_type, setting_label, setting_section) VALUES (?, ?, 'text', ?, 'General Settings')");

            foreach ($_POST['settings'] as $key => $value) {
                $val = trim($value);
                $stmtCheck->execute([$key]);
                if ((int)$stmtCheck->fetchColumn() > 0) {
                    $stmtUpdate->execute([$val, $key]);
                } else {
                    $stmtInsert->execute([$key, $val, $key]);
                }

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

        // 2. Handle Image Uploads
        if (isset($_FILES['images']) && is_array($_FILES['images']['tmp_name'])) {
            $uploadDir = __DIR__ . '/../assets/uploads/settings/';
            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $stmtCheck = $db->prepare("SELECT COUNT(*) FROM site_settings WHERE setting_key = ?");
            $stmtUpdate = $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = ?");
            $stmtInsert = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_type, setting_label, setting_section) VALUES (?, ?, 'image', ?, 'General Settings')");

            foreach ($_FILES['images']['tmp_name'] as $key => $tmpName) {
                if (!empty($tmpName) && $_FILES['images']['error'][$key] === UPLOAD_ERR_OK) {
                    $fileName = $_FILES['images']['name'][$key];
                    $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'ico'];

                    if (in_array($fileExt, $allowedExts)) {
                        $newFileName = $key . '_' . time() . '.' . $fileExt;
                        $targetPath = $uploadDir . $newFileName;

                        if (move_uploaded_file($tmpName, $targetPath)) {
                            // Store relative path in DB
                            $dbPath = 'assets/uploads/settings/' . $newFileName;
                            $stmtCheck->execute([$key]);
                            if ((int)$stmtCheck->fetchColumn() > 0) {
                                $stmtUpdate->execute([$dbPath, $key]);
                            } else {
                                $stmtInsert->execute([$key, $dbPath, $key]);
                            }
                        }
                    } else {
                        throw new Exception("Invalid file type for image setting: " . htmlspecialchars($key));
                    }
                }
            }
        }

        $db->commit();
        $successMessage = "Settings updated successfully!";
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $errorMessage = "Error saving settings: " . $e->getMessage();
    }
}

// Fetch all settings
$settings = [];
if ($db) {
    try {
        $stmt = $db->query("SELECT * FROM site_settings ORDER BY setting_section, id");
        if ($stmt) {
            $allSettings = $stmt->fetchAll();
        } else {
            throw new Exception("Table missing or query failed");
        }
    } catch (Exception $e) {
        // Table probably doesn't exist, let's create it
        $db->exec("CREATE TABLE IF NOT EXISTS site_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) NOT NULL UNIQUE,
            setting_value TEXT,
            setting_type ENUM('text', 'textarea', 'image') DEFAULT 'text',
            setting_label VARCHAR(255),
            setting_section VARCHAR(100) DEFAULT 'General'
        )");
        $allSettings = [];
    }
    
    // Canonical Default Settings across all homepage & CMS sections
    $allDefaultSettings = [
        // General Settings
        ['site_logo', 'assets/images/logo.png', 'image', 'Site Logo (Navbar)', 'General Settings'],
        ['site_favicon', 'assets/images/favicon.ico', 'image', 'Site Favicon', 'General Settings'],
        ['meta_title', 'IBIFF INDIA | Indo-Bangla International Film Festival', 'text', 'Meta Title', 'General Settings'],
        ['meta_description', 'Celebrating Cross-Border Cinema and connecting cultures through storytelling.', 'textarea', 'Meta Description', 'General Settings'],
        ['submit_film_link', 'https://filmfreeway.com', 'text', 'Global Submit Film URL', 'General Settings'],
        ['submit_film_text', 'SUBMIT YOUR FILM', 'text', 'Global Submit Film Button Text', 'General Settings'],

        // Highlights Overview
        ['highlights_section_title', 'FESTIVAL OVERVIEW & KEY HIGHLIGHTS', 'text', 'Section Heading', 'Highlights Overview'],
        ['highlights_dates_title', 'Festival Dates', 'text', 'Dates Card Title', 'Highlights Overview'],
        ['highlights_dates_subtitle', 'This hybrid festival will be held from:', 'textarea', 'Dates Card Subtitle', 'Highlights Overview'],
        ['highlights_dates_range', '18th to 24th January, 2026', 'text', 'Dates Range Display', 'Highlights Overview'],
        ['highlights_venue_title', 'Physical Venues', 'text', 'Venues Card Title', 'Highlights Overview'],
        ['highlights_venue_1', 'Press Club, Kolkata', 'text', 'Venue 1 (Name & City)', 'Highlights Overview'],
        ['highlights_venue_2', 'Rabindra Tirtha, Newtown', 'text', 'Venue 2 (Name & City)', 'Highlights Overview'],
        ['highlights_online_title', 'Online Festival', 'text', 'Online Festival Card Title', 'Highlights Overview'],
        ['highlights_online_subtitle', 'Streaming on', 'text', 'Online Festival Subtitle', 'Highlights Overview'],
        ['highlights_online_logo', '', 'image', 'Online Stream Partner Logo', 'Highlights Overview'],
        ['highlights_online_url', 'https://ibiffindia.com', 'text', 'Online Stream Target URL', 'Highlights Overview'],
        ['highlights_categories_title', 'Festival Categories', 'text', 'Categories Card Title', 'Highlights Overview'],
        ['highlights_categories_list', 'Short Film, Documentary, Music Video', 'textarea', 'Categories List (comma separated)', 'Highlights Overview'],

        // Special Initiative
        ['initiative_tag', 'A Special Initiative By', 'text', 'Initiative Tagline (Top)', 'Special Initiative'],
        ['initiative_org', 'Indo-Bangla International Film Festival', 'text', 'Initiative Organization Name', 'Special Initiative'],
        ['initiative_topic', 'WORLD ENVIRONMENT DAY 2026', 'text', 'Initiative Topic / Occasion', 'Special Initiative'],
        ['initiative_title', 'Whispers Of Tomorrow', 'text', 'Initiative Program Title', 'Special Initiative'],
        ['initiative_desc', 'A dedicated screening program highlighting Nature, Climate Change & Our Global Future.', 'textarea', 'Program Description', 'Special Initiative'],
        ['initiative_time_lbl', 'TIME', 'text', 'Time Label', 'Special Initiative'],
        ['initiative_time_val', '5:00 PM onwards', 'text', 'Time Value', 'Special Initiative'],
        ['initiative_date_lbl', 'DATE', 'text', 'Date Label', 'Special Initiative'],
        ['initiative_date_val', '4TH JUNE, 2026', 'text', 'Date Value', 'Special Initiative'],
        ['initiative_venue_lbl', 'VENUE', 'text', 'Venue Label', 'Special Initiative'],
        ['initiative_venue_val', 'PRESS CLUB, KOLKATA', 'text', 'Venue Value', 'Special Initiative'],

        // Vision & Mission
        ['mission_badge_val', '10+ Years', 'text', 'Years Badge (e.g. 10+ Years)', 'Vision & Mission'],
        ['mission_badge_lbl', 'Of Cinematic Excellence', 'text', 'Years Badge Subtitle', 'Vision & Mission'],
        ['mission_tag', 'Our Vision', 'text', 'Vision Section Tagline', 'Vision & Mission'],
        ['mission_title', 'BRIDGING CULTURES THROUGH CINEMA', 'text', 'Vision Section Title', 'Vision & Mission'],
        ['mission_subtitle', 'Uniting filmmakers, storytellers, and diverse audiences from across the globe under one roof.', 'textarea', 'Vision Subtitle', 'Vision & Mission'],
        ['mission_text', 'The International Indo-Bangla Film Festival (IBIFF) is a premier platform dedicated to showcasing the finest independent cinema.', 'textarea', 'Vision Main Description', 'Vision & Mission'],
        ['mission_image', 'https://images.unsplash.com/photo-1517604931442-7e0c8ed2963c?q=80&w=800', 'image', 'Vision Side Image', 'Vision & Mission'],
        ['mission_pill_1', 'Global Reach', 'text', 'Feature Pill 1', 'Vision & Mission'],
        ['mission_pill_2', 'Creative Synergy', 'text', 'Feature Pill 2', 'Vision & Mission'],
        ['mission_pill_3', 'Diverse Voices', 'text', 'Feature Pill 3', 'Vision & Mission'],
        ['mission_pill_4', 'Industry Network', 'text', 'Feature Pill 4', 'Vision & Mission'],

        // Why Join Us
        ['why_tag', 'Why Join Us?', 'text', 'Why Join Tagline', 'Why Join Us'],
        ['why_title', 'A PLATFORM FOR VISIONARIES', 'text', 'Why Join Title', 'Why Join Us'],
        ['why_subtitle', 'Elevate your filmmaking career by participating in a festival that truly values artistic merit, storytelling innovation, and impactful narratives. Our platform is designed to give your voice the spotlight it deserves.', 'textarea', 'Why Join Subtitle', 'Why Join Us'],
        ['why_item_1_title', 'International Exposure', 'text', 'Card 1 Title', 'Why Join Us'],
        ['why_item_1_desc', 'Your film will be showcased to a diverse audience and top industry executives.', 'textarea', 'Card 1 Description', 'Why Join Us'],
        ['why_item_2_title', 'Valuable Networking', 'text', 'Card 2 Title', 'Why Join Us'],
        ['why_item_2_desc', 'Connect with established directors, producers, and potential distributors.', 'textarea', 'Card 2 Description', 'Why Join Us'],
        ['why_item_3_title', 'Prestigious Awards', 'text', 'Card 3 Title', 'Why Join Us'],
        ['why_item_3_desc', 'Compete for globally recognized accolades and cash prizes.', 'textarea', 'Card 3 Description', 'Why Join Us'],
        ['why_item_4_title', 'Masterclasses', 'text', 'Card 4 Title', 'Why Join Us'],
        ['why_item_4_desc', 'Learn from the best in the business through exclusive interactive sessions.', 'textarea', 'Card 4 Description', 'Why Join Us'],

        // Moments & Memories
        ['moments_title', 'MOMENTS & MEMORIES', 'text', 'Memories Section Title', 'Moments & Memories'],
        ['moments_img_1', 'https://images.unsplash.com/photo-1492684223066-81342ee5ff30?q=80&w=600', 'image', 'Memory Photo 1', 'Moments & Memories'],
        ['moments_img_2', 'https://images.unsplash.com/photo-1505373877841-8d25f7d46678?q=80&w=600', 'image', 'Memory Photo 2', 'Moments & Memories'],
        ['moments_img_3', 'https://images.unsplash.com/photo-1489599849927-2ee91cede3ba?q=80&w=600', 'image', 'Memory Photo 3', 'Moments & Memories'],
        ['moments_img_4', 'https://images.unsplash.com/photo-1533174072545-7a4b6ad7a6c3?q=80&w=600', 'image', 'Memory Photo 4', 'Moments & Memories'],

        // Page - About
        ['about_tagline', 'Bridging the cinematic gap between India and Bangladesh.', 'text', 'About Us Tagline', 'Page - About'],
        ['about_history_title', 'THE HEART OF IBIFF INDIA', 'text', 'History Title', 'Page - About'],
        ['about_history_text', 'Founded with a passion for storytelling...', 'textarea', 'History Text', 'Page - About'],

        // Page Headers
        ['films_page_title', 'OFFICIAL SELECTION', 'text', 'Films Page Title', 'Page Headers'],
        ['films_page_subtitle', 'Discover the visionary cinematic works from across the globe.', 'text', 'Films Page Subtitle', 'Page Headers'],
        ['gallery_page_title', 'FESTIVAL GALLERY', 'text', 'Gallery Page Title', 'Page Headers'],
        ['gallery_page_subtitle', 'MOMENTS THAT DEFINE CINEMA', 'text', 'Gallery Page Subtitle', 'Page Headers'],
        ['gallery_header_bg', 'assets/images/gallery-header.png', 'image', 'Gallery Hero Background', 'Page Headers'],
        ['festinfo_page_title', 'FESTIVAL INFO', 'text', 'Festival Info Title', 'Page Headers'],
        ['festinfo_page_subtitle', 'SCREENINGS, TALKS & MASTERCLASSES', 'text', 'Festival Info Subtitle', 'Page Headers'],

        // Contact & Social
        ['contact_address', 'P-191A C.I.T Road, Scheme IVM, Phool Bagan, Kolkata - 700010', 'textarea', 'Office Address', 'Contact & Social'],
        ['contact_phone', '+91 9674933641', 'text', 'Contact Phone', 'Contact & Social'],
        ['contact_email', 'info@ibiffindia.com', 'text', 'Contact Email', 'Contact & Social'],
        ['social_facebook', 'https://www.facebook.com/share/1H4aNTKbbE/', 'text', 'Facebook URL', 'Contact & Social'],
        ['social_instagram', 'https://www.instagram.com/p/DWvcu6FEhbg/?igsh=YmF6czJncjRsMTky', 'text', 'Instagram URL', 'Contact & Social'],
        ['social_twitter', '#', 'text', 'Twitter / X URL', 'Contact & Social'],
        ['social_youtube', 'https://youtube.com/@ibiffindia?si=bNemnijEP6h3tbXH', 'text', 'YouTube URL', 'Contact & Social'],
    ];

    // Synchronize missing default keys or re-categorize legacy section names
    $stmtCheckKey = $db->prepare("SELECT COUNT(*) FROM site_settings WHERE setting_key = ?");
    $stmtInsertKey = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_type, setting_label, setting_section) VALUES (?, ?, ?, ?, ?)");
    $stmtUpdateSection = $db->prepare("UPDATE site_settings SET setting_section = ?, setting_label = ?, setting_type = ? WHERE setting_key = ? AND setting_section IN ('General', 'Page - Homepage', 'Mission', 'Why Join', 'Highlights', '')");

    foreach ($allDefaultSettings as $ds) {
        $stmtCheckKey->execute([$ds[0]]);
        if ((int)$stmtCheckKey->fetchColumn() === 0) {
            $stmtInsertKey->execute([$ds[0], $ds[1], $ds[2], $ds[3], $ds[4]]);
        } else {
            $stmtUpdateSection->execute([$ds[4], $ds[3], $ds[2], $ds[0]]);
        }
    }

    // Refresh settings after sync
    $stmt = $db->query("SELECT * FROM site_settings ORDER BY id ASC");
    $allSettings = $stmt->fetchAll();

    // Group settings with clean tab ordering
    $tabOrder = [
        'General Settings',
        'Highlights Overview',
        'Special Initiative',
        'Vision & Mission',
        'Why Join Us',
        'Moments & Memories',
        'Page - About',
        'Page Headers',
        'Contact & Social'
    ];

    $tempSettings = [];
    foreach ($allSettings as $setting) {
        if ($setting['setting_section'] === 'Welcome') {
            continue;
        }
        $sec = $setting['setting_section'];
        if (!isset($tempSettings[$sec])) {
            $tempSettings[$sec] = [];
        }
        $tempSettings[$sec][] = $setting;
    }

    $settings = [];
    foreach ($tabOrder as $secName) {
        if (isset($tempSettings[$secName])) {
            $settings[$secName] = $tempSettings[$secName];
            unset($tempSettings[$secName]);
        }
    }
    foreach ($tempSettings as $secName => $items) {
        $settings[$secName] = $items;
    }
}
?>

<!-- Content Header (Page header) -->
<div class="content-header">
  <div class="container-fluid">
    <div class="row mb-2">
      <div class="col-sm-6">
        <h1 class="m-0 text-dark"><i class="fas fa-cogs text-warning mr-2"></i>Website CMS</h1>
      </div>
      <div class="col-sm-6">
        <ol class="breadcrumb float-sm-right">
          <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
          <li class="breadcrumb-item active">Settings</li>
        </ol>
      </div>
    </div>
  </div>
</div>

<!-- Main content -->
<section class="content">
  <div class="container-fluid">

    <?php if (!empty($successMessage)): ?>
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
            <i class="icon fas fa-check"></i> <?php echo $successMessage; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($errorMessage)): ?>
        <div class="alert alert-danger alert-dismissible">
            <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
            <i class="icon fas fa-ban"></i> <?php echo $errorMessage; ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" data-upload-progress="true">
        <div class="card card-dark card-tabs">
            <div class="card-header p-0 pt-1">
                <ul class="nav nav-tabs flex-wrap" id="settingsTabs" role="tablist">
                    <?php 
                    $sections = array_keys($settings);
                    $activeClass = 'active';
                    $tabIcons = [
                        'General Settings' => 'fa-sliders-h',
                        'Highlights Overview' => 'fa-star',
                        'Special Initiative' => 'fa-leaf',
                        'Vision & Mission' => 'fa-bullseye',
                        'Why Join Us' => 'fa-trophy',
                        'Moments & Memories' => 'fa-images',
                        'Page - About' => 'fa-info-circle',
                        'Page Headers' => 'fa-heading',
                        'Contact & Social' => 'fa-address-book'
                    ];
                    foreach ($sections as $sec):
                        $tabId = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $sec));
                        $icon = $tabIcons[$sec] ?? 'fa-cog';
                    ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $activeClass; ?>" id="tab-<?php echo $tabId; ?>" data-toggle="pill" href="#content-<?php echo $tabId; ?>" role="tab" aria-controls="content-<?php echo $tabId; ?>" aria-selected="<?php echo $activeClass ? 'true' : 'false'; ?>">
                                <i class="fas <?php echo $icon; ?> mr-1"></i> <?php echo htmlspecialchars($sec); ?>
                            </a>
                        </li>
                    <?php 
                        $activeClass = ''; 
                    endforeach; 
                    ?>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content" id="settingsTabsContent">
                    <?php 
                    $activeClass = 'show active';
                    foreach ($sections as $sec):
                        $secSettings = isset($settings[$sec]) ? $settings[$sec] : [];
                        $tabId = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $sec));
                    ?>
                        <div class="tab-pane fade <?php echo $activeClass; ?>" id="content-<?php echo $tabId; ?>" role="tabpanel" aria-labelledby="tab-<?php echo $tabId; ?>">
                            <h4 class="mb-4 pb-2 border-bottom"><?php echo htmlspecialchars($sec); ?> Configurations</h4>
                            <div class="row">
                                <?php foreach ($secSettings as $setting): ?>
                                    <div class="col-12 <?php echo ($setting['setting_type'] === 'textarea') ? 'col-lg-12' : 'col-lg-6'; ?> mb-4">
                                        <div class="form-group">
                                            <label class="text-dark font-weight-bold"><?php echo htmlspecialchars($setting['setting_label']); ?></label>
                                            <small class="text-muted d-block mb-2">Key: <code><?php echo htmlspecialchars($setting['setting_key']); ?></code></small>
                                            
                                            <?php if ($setting['setting_type'] === 'image'): ?>
                                                <div class="d-flex align-items-center">
                                                    <div class="border rounded bg-light p-2 mr-3 d-flex align-items-center justify-content-center" style="width: 120px; height: 120px; overflow: hidden; flex-shrink: 0;">
                                                        <?php if (!empty($setting['setting_value'])): ?>
                                                            <?php 
                                                            $imgSrc = (strpos($setting['setting_value'], 'http') === 0) ? $setting['setting_value'] : '../' . $setting['setting_value'];
                                                            ?>
                                                            <img src="<?php echo htmlspecialchars($imgSrc); ?>" class="img-fluid rounded" style="max-height: 100%; object-fit: contain;" alt="Preview">
                                                        <?php else: ?>
                                                            <span class="text-muted small">No Image</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="flex-grow-1">
                                                        <div class="custom-file mb-2">
                                                            <input type="file" name="images[<?php echo htmlspecialchars($setting['setting_key']); ?>]" class="custom-file-input" id="file_<?php echo htmlspecialchars($setting['setting_key']); ?>" accept="image/*">
                                                            <label class="custom-file-label" for="file_<?php echo htmlspecialchars($setting['setting_key']); ?>">Choose file to upload</label>
                                                        </div>
                                                        <div class="input-group input-group-sm">
                                                            <div class="input-group-prepend">
                                                                <span class="input-group-text"><i class="fas fa-link mr-1"></i> Or Image URL / Path</span>
                                                            </div>
                                                            <input type="text" name="settings[<?php echo htmlspecialchars($setting['setting_key']); ?>]" class="form-control" value="<?php echo htmlspecialchars($setting['setting_value']); ?>" placeholder="Enter URL or upload file above">
                                                        </div>
                                                        <small class="text-muted d-block mt-1">Upload a file or paste an image URL directly.</small>
                                                    </div>
                                                </div>
                                            <?php elseif ($setting['setting_type'] === 'textarea'): ?>
                                                <textarea name="settings[<?php echo htmlspecialchars($setting['setting_key']); ?>]" class="form-control" rows="4"><?php echo htmlspecialchars($setting['setting_value']); ?></textarea>
                                            <?php else: ?>
                                                <input type="text" name="settings[<?php echo htmlspecialchars($setting['setting_key']); ?>]" class="form-control" value="<?php echo htmlspecialchars($setting['setting_value']); ?>">
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php 
                        $activeClass = ''; 
                    endforeach; 
                    ?>
                </div>
            </div>
            <!-- /.card-body -->
            <div class="card-footer bg-white d-flex justify-content-between align-items-center">
                <span class="text-muted small"><i class="fas fa-info-circle mr-1"></i> Make sure to review all tabs before saving.</span>
                <button type="submit" class="btn btn-gold px-5 py-2"><i class="fas fa-save mr-2"></i> Save Changes</button>
            </div>
        </div>
    </form>

  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
<script>
// Update custom file input label on selection
$(function () {
  $('.custom-file-input').on('change',function(){
    var fileName = $(this).val().split('\\').pop();
    $(this).next('.custom-file-label').addClass("selected").html(fileName);
  })
})
</script>
