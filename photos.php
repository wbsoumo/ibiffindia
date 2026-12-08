<?php 
$pageTitle = "Gallery - Photos";
require_once 'includes/header.php'; 
require_once 'includes/navbar.php'; 
require_once 'includes/db.php';

if ($db) {
    ensureGallerySchema($db);
    ensureEditionsSchema($db);
}

$yearData = getEditionYears($db, 'gallery');
$years = $yearData['years'];
$dbYears = $yearData['dbYears'];

$selectedYear = isset($_GET['year']) ? normalizeYear($_GET['year']) : (!empty($dbYears) ? $dbYears[0] : $years[0]);

// Count photos per year
$yearCounts = [];
if ($db) {
    try {
        $cStmt = $db->query("SELECT year, COUNT(*) AS cnt FROM gallery GROUP BY year");
        if ($cStmt) {
            foreach ($cStmt->fetchAll() as $row) {
                $ny = normalizeYear($row['year']);
                $yearCounts[$ny] = ($yearCounts[$ny] ?? 0) + intval($row['cnt']);
            }
        }
    } catch (Exception $e) {}
}

// Fetch edition metadata if configured
$editionInfo = null;
if ($db) {
    try {
        $edStmt = $db->prepare("SELECT * FROM editions WHERE year = ? AND is_active = 1 LIMIT 1");
        $edStmt->execute([$selectedYear]);
        $editionInfo = $edStmt->fetch();
    } catch (Exception $e) {}
}

// Fetch Images from DB
$gallery = fetchByEditionYear($db, 'gallery', $selectedYear, 'uploaded_at DESC');

// Sample images if DB is empty
$sampleImages = [
    ['title' => 'Award Ceremony', 'category' => 'Award Ceremony', 'image' => 'https://images.unsplash.com/photo-1514525253361-bee8718a300a?q=80&w=800'],
    ['title' => 'Red Carpet Moments', 'category' => 'Red Carpet', 'image' => 'https://images.unsplash.com/photo-1492684223066-81342ee5ff30?q=80&w=800'],
    ['title' => 'Director Talk', 'category' => 'Masterclass', 'image' => 'https://images.unsplash.com/photo-1478720568477-152d9b164e26?q=80&w=800'],
    ['title' => 'Panel Discussion', 'category' => 'Panel Discussion', 'image' => 'https://images.unsplash.com/photo-1505373877841-8d25f7d46678?q=80&w=800'],
    ['title' => 'Film Screening', 'category' => 'Film Screening', 'image' => 'https://images.unsplash.com/photo-1489599849927-2ee91cede3ba?q=80&w=800'],
    ['title' => 'Closing Ceremony', 'category' => 'Award Ceremony', 'image' => 'https://images.unsplash.com/photo-1533174072545-7a4b6ad7a6c3?q=80&w=800'],
];

if (empty($gallery)) {
    $gallery = $sampleImages;
    $isSample = true;
} else {
    $isSample = false;
}

// Collect categories present in active set
$categories = [];
foreach ($gallery as $item) {
    $cat = !empty($item['category']) ? $item['category'] : 'General';
    if (!in_array($cat, $categories, true)) {
        $categories[] = $cat;
    }
}
sort($categories);

$galleryHeaderBg = getSetting('gallery_header_bg', 'assets/images/gallery-header.png');
if (empty($galleryHeaderBg) || !file_exists(__DIR__ . '/' . $galleryHeaderBg) && strpos($galleryHeaderBg, 'http') !== 0) {
    $galleryHeaderBg = 'assets/images/gallery-header.png';
}
?>

<!-- Cinematic Page Header -->
<section class="hero-section" style="background-image: url('<?php echo htmlspecialchars($galleryHeaderBg); ?>');">
    <div class="hero-bg-overlay"></div>
    <div class="container hero-content text-center">
        <span class="badge bg-danger text-uppercase px-3 py-2 mb-3 fw-bold" style="letter-spacing: 2px;">Festival Archive</span>
        <h1 class="hero-title text-uppercase">
            <?php 
            $galTitle = getSetting('gallery_page_title', 'FESTIVAL GALLERY');
            $parts = explode(' ', $galTitle);
            if (count($parts) > 1) {
                $last = array_pop($parts);
                echo htmlspecialchars(implode(' ', $parts)) . ' <span class="red">' . htmlspecialchars($last) . '</span>';
            } else {
                echo htmlspecialchars($galTitle);
            }
            ?>
        </h1>
        <p class="lead text-white fw-bold hero-subtitle-text mb-0"><?php echo htmlspecialchars(getSetting('gallery_page_subtitle', 'MOMENTS THAT DEFINE CINEMA')); ?></p>
    </div>
</section>

<section class="inner-section bg-white text-black">
    <div class="container">
        <!-- Year Filter Pills -->
        <div class="year-filter d-flex justify-content-center flex-wrap gap-2 mb-4" data-aos="fade-up">
            <?php foreach($years as $year): 
                $cnt = $yearCounts[$year] ?? 0;
            ?>
                <a href="photos.php?year=<?php echo $year; ?>" 
                   class="btn rounded-pill <?php echo ($selectedYear == $year) ? 'btn-red shadow-sm' : 'btn-outline-dark'; ?> px-3 px-md-4 fw-bold">
                    <?php echo $year; ?> EDITION
                    <?php if ($cnt > 0): ?>
                        <span class="badge <?php echo ($selectedYear == $year) ? 'bg-white text-danger' : 'bg-dark text-white'; ?> ms-1 rounded-pill"><?php echo $cnt; ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($editionInfo): ?>
        <div class="edition-banner bg-light border rounded-4 p-3 p-md-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3 shadow-xs" data-aos="fade-up">
            <div>
                <span class="badge bg-danger mb-1"><?php echo $selectedYear; ?> EDITION</span>
                <h5 class="fw-bold mb-0 text-navy"><?php echo htmlspecialchars($editionInfo['title']); ?></h5>
                <?php if (!empty($editionInfo['subtitle'])): ?>
                    <p class="small text-muted mb-0"><?php echo htmlspecialchars($editionInfo['subtitle']); ?></p>
                <?php endif; ?>
            </div>
            <div class="text-md-end small fw-bold text-muted">
                <?php if (!empty($editionInfo['dates_text'])): ?>
                    <div><i class="fas fa-calendar-alt text-danger me-1"></i> <?php echo htmlspecialchars($editionInfo['dates_text']); ?></div>
                <?php endif; ?>
                <?php if (!empty($editionInfo['venue_text'])): ?>
                    <div><i class="fas fa-map-marker-alt text-danger me-1"></i> <?php echo htmlspecialchars($editionInfo['venue_text']); ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Category Filter Chips -->
        <?php if (count($categories) > 1): ?>
        <div class="category-filter d-flex justify-content-center flex-wrap gap-2 mb-4" data-aos="fade-up">
            <button type="button" class="btn btn-sm btn-dark rounded-pill px-3 gallery-cat-btn active" data-category="all">
                All (<?php echo count($gallery); ?>)
            </button>
            <?php foreach ($categories as $cat): ?>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 gallery-cat-btn" data-category="<?php echo htmlspecialchars($cat); ?>">
                    <?php echo htmlspecialchars($cat); ?>
                </button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="row g-3 g-md-4 mt-2" id="galleryGrid">
            <?php foreach($gallery as $idx => $img): 
                $imgSrc = (strpos($img['image'], 'http') === 0 || $isSample) ? $img['image'] : 'assets/uploads/gallery/' . $img['image'];
                $imgCat = !empty($img['category']) ? $img['category'] : 'General';
            ?>
            <div class="col-6 col-md-4 col-lg-3 gallery-item-col" data-category="<?php echo htmlspecialchars($imgCat); ?>" data-aos="fade-up" data-aos-delay="<?php echo min(($idx % 4) * 60, 200); ?>">
                <div class="gallery-card-modern h-100 bg-white rounded-3 shadow-sm border overflow-hidden">
                    <a href="<?php echo htmlspecialchars($imgSrc); ?>" 
                       class="glightbox" 
                       data-gallery="ibiff-<?php echo $selectedYear; ?>"
                       data-title="<?php echo htmlspecialchars($img['title']); ?>"
                       data-description="<?php echo htmlspecialchars($imgCat . ' • ' . $selectedYear . ' Edition'); ?>">
                        <div class="gallery-img-wrapper">
                            <img src="<?php echo htmlspecialchars($imgSrc); ?>" 
                                 loading="lazy"
                                 onerror="this.src='https://images.unsplash.com/photo-1492684223066-81342ee5ff30?q=80&w=800'" 
                                 alt="<?php echo htmlspecialchars($img['title']); ?>" class="img-fluid w-100">
                            <span class="gallery-cat-pill badge bg-dark bg-opacity-75 text-white"><?php echo htmlspecialchars($imgCat); ?></span>
                            <div class="gallery-overlay">
                                <div class="text-center text-white px-2">
                                    <i class="fas fa-expand-alt fa-lg mb-2"></i>
                                    <div class="small fw-bold text-uppercase" style="letter-spacing: 1px;">View Photo</div>
                                </div>
                            </div>
                        </div>
                    </a>
                    <div class="p-2 p-md-3 text-center">
                        <h6 class="text-black mb-1 fw-bold text-uppercase text-truncate small" style="letter-spacing: 0.6px;" title="<?php echo htmlspecialchars($img['title']); ?>">
                            <?php echo htmlspecialchars($img['title']); ?>
                        </h6>
                        <p class="text-muted mb-0 fw-semibold" style="font-size: 0.72rem;"><?php echo $selectedYear; ?> EDITION</p>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <?php if ($isSample): ?>
        <div class="text-center mt-4 py-3 px-3 bg-light rounded-3 border" data-aos="fade-up">
            <p class="text-muted mb-0 fw-bold small text-uppercase" style="letter-spacing: 1.5px;">
                <i class="fas fa-camera me-2 red"></i> Showing archive highlight placeholders for <?php echo $selectedYear; ?> (no custom photos uploaded for this year yet)
            </p>
        </div>
        <?php endif; ?>
    </div>
</section>

<style>
.gallery-card-modern {
    transition: transform 0.35s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.35s ease, border-color 0.35s ease;
    border-color: rgba(3, 27, 51, 0.08) !important;
}
.gallery-card-modern:hover {
    transform: translateY(-6px);
    box-shadow: 0 18px 36px rgba(3, 27, 51, 0.12) !important;
    border-color: var(--gold-solid) !important;
}
.gallery-img-wrapper {
    position: relative;
    overflow: hidden;
    aspect-ratio: 4 / 3;
    background: #0a101a;
}
.gallery-img-wrapper img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.6s cubic-bezier(0.16, 1, 0.3, 1);
}
.gallery-cat-pill {
    position: absolute;
    top: 10px;
    left: 10px;
    z-index: 2;
    font-size: 0.65rem;
    letter-spacing: 0.5px;
    backdrop-filter: blur(6px);
}
.gallery-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(135deg, rgba(214, 0, 0, 0.55) 0%, rgba(3, 27, 51, 0.72) 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.35s ease;
    z-index: 3;
}
.gallery-card-modern:hover .gallery-img-wrapper img {
    transform: scale(1.09);
}
.gallery-card-modern:hover .gallery-overlay {
    opacity: 1;
}
.gallery-cat-btn.active {
    background-color: var(--primary-navy);
    color: #fff;
    border-color: var(--primary-navy);
}
</style>

<!-- GLightbox -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/glightbox/dist/css/glightbox.min.css" />
<script src="https://cdn.jsdelivr.net/gh/mcstudios/glightbox/dist/js/glightbox.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof GLightbox !== 'undefined') {
        GLightbox({
            touchNavigation: true,
            loop: true,
            autoplayVideos: true
        });
    }

    var catButtons = document.querySelectorAll('.gallery-cat-btn');
    var items = document.querySelectorAll('.gallery-item-col');
    catButtons.forEach(function(btn) {
        btn.addEventListener('click', function() {
            catButtons.forEach(function(b) {
                b.classList.remove('active', 'btn-dark');
                b.classList.add('btn-outline-secondary');
            });
            btn.classList.add('active', 'btn-dark');
            btn.classList.remove('btn-outline-secondary');

            var cat = btn.getAttribute('data-category');
            items.forEach(function(item) {
                if (cat === 'all' || item.getAttribute('data-category') === cat) {
                    item.classList.remove('d-none');
                } else {
                    item.classList.add('d-none');
                }
            });
        });
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>
