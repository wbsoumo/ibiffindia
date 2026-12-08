<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

$slug = isset($_GET['slug']) ? sanitize($_GET['slug']) : null;
$id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$slug && !$id) {
    redirect('films.php');
}

// Fetch Film from DB
if ($slug) {
    $stmt = $db->prepare("SELECT * FROM films WHERE slug = ?");
    $stmt->execute([$slug]);
} else {
    $stmt = $db->prepare("SELECT * FROM films WHERE id = ?");
    $stmt->execute([$id]);
}
$film = $stmt->fetch();

if (!$film) {
    redirect('films.php');
}

// Fetch Album Photos
$album_photos = [];
try {
    $stmtPhotos = $db->prepare("SELECT photo_path FROM film_photos WHERE film_id = ? ORDER BY created_at ASC");
    if ($stmtPhotos) {
        $stmtPhotos->execute([$film['id']]);
        $album_photos = $stmtPhotos->fetchAll(PDO::FETCH_COLUMN);
    }
} catch (PDOException $e) {
    // If table doesn't exist, auto-create it to prevent 500 error
    $db->exec("CREATE TABLE IF NOT EXISTS film_photos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        film_id INT NOT NULL,
        photo_path VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
}

$pageTitle = $film['title'];
require_once 'includes/header.php';
require_once 'includes/navbar.php';

// Parse Trailer
$yt_url = $film['trailer_url'] ?? '';
$yt_id = "";
if (preg_match('/(embed\/|v=)([^&?]+)/', $yt_url, $matches)) {
    $yt_id = $matches[2];
}
$posterUrl = (!empty($film['poster']) && strpos($film['poster'], 'http') === 0) ? $film['poster'] : 'assets/uploads/posters/' . ($film['poster'] ?? '');
$bannerUrl = (!empty($film['banner']) && strpos($film['banner'], 'http') === 0) ? $film['banner'] : 'assets/uploads/films/' . ($film['banner'] ?? '');
if (empty($film['banner'])) {
    $bannerUrl = "https://images.unsplash.com/photo-1485846234645-a62644f84728?q=80&w=1920"; // Default cinematic backdrop
}
?>

<style>
    body { background-color: #080a0e; color: #f0f0f0; }
    .film-hero {
        position: relative;
        min-height: 460px;
        padding-top: 100px;
        display: flex;
        align-items: flex-end;
        background-size: cover;
        background-position: center top;
        background-attachment: fixed;
    }
    .film-hero::before {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(to bottom, rgba(8, 10, 14, 0.45) 0%, rgba(8, 10, 14, 1) 100%);
    }
    .film-hero .hero-content {
        position: relative;
        width: 100%;
        padding-bottom: 2.5rem;
        z-index: 2;
    }
    .film-hero h1 {
        font-size: clamp(1.75rem, 4vw, 3.25rem);
        color: #ffffff !important;
    }
    .film-poster {
        width: 100%;
        max-width: 300px;
        border-radius: 10px;
        box-shadow: 0 15px 40px rgba(0,0,0,0.8);
        border: 1px solid rgba(255,255,255,0.1);
        position: relative;
        z-index: 3;
    }
    @media (min-width: 992px) {
        .film-hero {
            height: 68vh;
        }
        .film-poster {
            margin-top: -150px;
        }
    }
    @media (max-width: 991px) {
        .film-hero {
            min-height: 320px;
            background-attachment: scroll;
            padding-top: 105px;
        }
        .film-poster {
            margin-top: -40px;
            max-width: 220px;
        }
        .film-hero .hero-content {
            padding-bottom: 3rem;
        }
    }
    .text-gold { color: #d4af37; }
    .bg-dark-glass {
        background: rgba(20, 24, 30, 0.6);
        backdrop-filter: blur(10px);
        border: 1px solid rgba(255,255,255,0.05);
    }
    .stat-divider { width: 1px; height: 40px; background: rgba(255,255,255,0.1); }
    .album-img {
        width: 100%;
        height: 200px;
        object-fit: cover;
        border-radius: 8px;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
        cursor: pointer;
    }
    .album-img:hover {
        transform: scale(1.05);
        box-shadow: 0 10px 20px rgba(0,0,0,0.5);
    }
    .trailer-container {
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 20px 50px rgba(0,0,0,0.5);
        border: 1px solid rgba(255,255,255,0.1);
    }
</style>

<!-- Hero Backdrop -->
<div class="film-hero" style="background-image: url('<?php echo htmlspecialchars($bannerUrl); ?>');">
    <div class="hero-content container">
        <div class="row">
            <div class="col-lg-3 d-none d-lg-block"></div> <!-- Spacer for poster -->
            <div class="col-lg-9 text-center text-lg-start">
                <?php if (!empty($film['festival_status'])): ?>
                    <span class="badge bg-danger text-uppercase px-3 py-2 mb-2"><?php echo htmlspecialchars($film['festival_status']); ?></span>
                <?php endif; ?>
                <?php if (!empty($film['awards'])): ?>
                    <span class="badge bg-warning text-dark text-uppercase px-3 py-2 mb-2 ms-1"><i class="fas fa-trophy me-1"></i><?php echo htmlspecialchars($film['awards']); ?></span>
                <?php endif; ?>
                <h1 class="display-3 fw-bold text-white mb-2" style="font-family: 'Cinzel', serif; letter-spacing: 2px;">
                    <?php echo htmlspecialchars($film['title']); ?>
                </h1>
                
                <div class="d-flex flex-wrap justify-content-center justify-content-lg-start align-items-center gap-3 mb-3 text-uppercase small fw-bold" style="letter-spacing: 1px; color: #a0a5b0;">
                    <span><?php echo $film['year']; ?></span>
                    <?php if (!empty($film['age_rating'])): ?>
                        <span>•</span>
                        <span class="border border-secondary px-2 rounded"><?php echo $film['age_rating']; ?></span>
                    <?php endif; ?>
                    <span>•</span>
                    <span><?php echo $film['duration']; ?></span>
                    <?php if (!empty($film['genre'])): ?>
                        <span>•</span>
                        <span class="text-gold"><?php echo $film['genre']; ?></span>
                    <?php endif; ?>
                </div>

                <?php if (!empty($film['tagline'])): ?>
                    <p class="fs-5 fst-italic mb-0" style="color: #ccc;">"<?php echo htmlspecialchars($film['tagline']); ?>"</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Main Content Area -->
<div class="container pb-5">
    <div class="row g-5">
        
        <!-- Left Sidebar (Poster & Quick Stats) -->
        <div class="col-lg-3 text-center text-lg-start">
            <img src="<?php echo htmlspecialchars($posterUrl); ?>" class="film-poster mb-4 mx-auto" alt="Poster">
            
            <div class="bg-dark-glass p-4 rounded-4 mb-4 text-center">
                <div class="d-flex justify-content-around align-items-center mb-3">
                    <div>
                        <div class="text-gold h3 mb-0 fw-bold"><i class="fas fa-star me-1"></i><?php echo $film['rating_score'] ?: '-'; ?></div>
                        <div class="small text-muted text-uppercase" style="font-size: 0.7rem; letter-spacing: 1px;">IMDb Rating</div>
                    </div>
                    <div class="stat-divider"></div>
                    <div>
                        <div class="text-white h3 mb-0 fw-bold"><i class="fas fa-fire text-danger me-1"></i><?php echo $film['popularity_score'] ?: '-'; ?></div>
                        <div class="small text-muted text-uppercase" style="font-size: 0.7rem; letter-spacing: 1px;">Popularity</div>
                    </div>
                </div>
                <button class="btn btn-outline-light w-100 rounded-pill text-uppercase fw-bold" style="letter-spacing: 1px; font-size: 0.8rem;">
                    <i class="fas fa-plus me-2"></i> Add to Watchlist
                </button>
            </div>

            <div class="mb-4">
                <h6 class="text-uppercase text-muted fw-bold border-bottom border-secondary pb-2 mb-3" style="letter-spacing: 2px; font-size: 0.8rem;">Info</h6>
                <div class="mb-2"><strong class="text-white">Director:</strong> <span class="text-gold"><?php echo htmlspecialchars($film['director']); ?></span></div>
                <?php if($film['writers']): ?><div class="mb-2"><strong class="text-white">Writers:</strong> <span style="color:#aaa;"><?php echo htmlspecialchars($film['writers']); ?></span></div><?php endif; ?>
                <?php if($film['producer']): ?><div class="mb-2"><strong class="text-white">Producer:</strong> <span style="color:#aaa;"><?php echo htmlspecialchars($film['producer']); ?></span></div><?php endif; ?>
                <?php if($film['country']): ?><div class="mb-2"><strong class="text-white">Country:</strong> <span style="color:#aaa;"><?php echo htmlspecialchars($film['country']); ?></span></div><?php endif; ?>
                <?php if($film['language']): ?><div class="mb-2"><strong class="text-white">Language:</strong> <span style="color:#aaa;"><?php echo htmlspecialchars($film['language']); ?></span></div><?php endif; ?>
            </div>

            <!-- Technical & Production Specs -->
            <?php if(!empty($film['production_company']) || !empty($film['filming_locations']) || !empty($film['budget']) || !empty($film['aspect_ratio']) || !empty($film['sound_mix'])): ?>
            <div class="mb-4">
                <h6 class="text-uppercase text-muted fw-bold border-bottom border-secondary pb-2 mb-3" style="letter-spacing: 2px; font-size: 0.8rem;">Production & Tech</h6>
                <?php if(!empty($film['production_company'])): ?><div class="mb-2"><strong class="text-white">Company:</strong> <span style="color:#aaa;"><?php echo htmlspecialchars($film['production_company']); ?></span></div><?php endif; ?>
                <?php if(!empty($film['filming_locations'])): ?><div class="mb-2"><strong class="text-white">Locations:</strong> <span style="color:#aaa;"><?php echo htmlspecialchars($film['filming_locations']); ?></span></div><?php endif; ?>
                <?php if(!empty($film['budget'])): ?><div class="mb-2"><strong class="text-white">Budget/Box Office:</strong> <span style="color:#aaa;"><?php echo htmlspecialchars($film['budget']); ?></span></div><?php endif; ?>
                <?php if(!empty($film['aspect_ratio'])): ?><div class="mb-2"><strong class="text-white">Aspect Ratio:</strong> <span style="color:#aaa;"><?php echo htmlspecialchars($film['aspect_ratio']); ?></span></div><?php endif; ?>
                <?php if(!empty($film['sound_mix'])): ?><div class="mb-2"><strong class="text-white">Sound Mix:</strong> <span style="color:#aaa;"><?php echo htmlspecialchars($film['sound_mix']); ?></span></div><?php endif; ?>
            </div>
            <?php endif; ?>

        </div>

        <!-- Right Content (Trailer, Synopsis, Album) -->
        <div class="col-lg-9 pt-lg-4">
            
            <!-- Trailer Section -->
            <?php if ($yt_id): ?>
                <div class="trailer-container mb-5 ratio ratio-21x9 bg-black">
                    <iframe src="https://www.youtube.com/embed/<?php echo $yt_id; ?>?autoplay=0&rel=0&modestbranding=1" title="YouTube video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe>
                </div>
            <?php elseif (!empty($yt_url)): ?>
                <!-- Direct Video link fallback -->
                <div class="trailer-container mb-5 ratio ratio-21x9 bg-black">
                    <video controls class="w-100 h-100 object-fit-cover">
                        <source src="<?php echo htmlspecialchars($yt_url); ?>" type="video/mp4">
                        Your browser does not support the video tag.
                    </video>
                </div>
            <?php endif; ?>

            <!-- Synopsis -->
            <h4 class="text-uppercase fw-bold text-white mb-3" style="letter-spacing: 2px;">Synopsis</h4>
            <p class="fs-5 mb-5" style="color: #b0b5c0; line-height: 1.8;">
                <?php echo nl2br(htmlspecialchars($film['synopsis'])); ?>
            </p>

            <?php if (!empty($film['directors_statement'])): ?>
                <div class="mt-4 mb-5 p-4 rounded-4" style="background: rgba(255, 255, 255, 0.02); border-left: 3px solid rgba(255,255,255,0.2);">
                    <h6 class="text-uppercase fw-bold text-white mb-3" style="letter-spacing: 2px; font-size: 0.85rem;"><i class="fas fa-comment-dots text-secondary me-2"></i>Director's Statement</h6>
                    <p class="fs-5 fst-italic mb-0" style="color: #c0c5d0; font-family: Georgia, serif;">
                        "<?php echo nl2br(htmlspecialchars($film['directors_statement'])); ?>"
                    </p>
                </div>
            <?php endif; ?>

            <?php if (!empty($film['cast']) || !empty($film['cinematographer']) || !empty($film['composer']) || !empty($film['editor'])): ?>
                <h4 class="text-uppercase fw-bold text-white mb-4" style="letter-spacing: 2px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 10px;">Cast & Crew</h4>
                
                <?php if (!empty($film['cast'])): ?>
                    <div class="mb-4">
                        <h6 class="text-uppercase text-muted fw-bold mb-2" style="font-size: 0.75rem; letter-spacing: 1px;">Cast</h6>
                        <p class="fs-6" style="color: #b0b5c0;">
                            <?php echo htmlspecialchars($film['cast']); ?>
                        </p>
                    </div>
                <?php endif; ?>
                
                <div class="row mb-5">
                    <?php if (!empty($film['cinematographer'])): ?>
                        <div class="col-md-4 mb-3">
                            <h6 class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.75rem; letter-spacing: 1px;">Cinematography</h6>
                            <div class="text-white"><?php echo htmlspecialchars($film['cinematographer']); ?></div>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($film['composer'])): ?>
                        <div class="col-md-4 mb-3">
                            <h6 class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.75rem; letter-spacing: 1px;">Original Score</h6>
                            <div class="text-white"><?php echo htmlspecialchars($film['composer']); ?></div>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($film['editor'])): ?>
                        <div class="col-md-4 mb-3">
                            <h6 class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.75rem; letter-spacing: 1px;">Editor</h6>
                            <div class="text-white"><?php echo htmlspecialchars($film['editor']); ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Photo Album Section -->
            <?php if (!empty($album_photos)): ?>
                <h4 class="text-uppercase fw-bold text-white mb-4 mt-5" style="letter-spacing: 2px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 10px;">
                    <i class="fas fa-images text-gold me-2"></i> Photo Gallery
                </h4>
                <div class="row g-3 mb-5">
                    <?php foreach ($album_photos as $photo): ?>
                        <div class="col-6 col-md-4 col-lg-3">
                            <a href="<?php echo htmlspecialchars($photo); ?>" target="_blank">
                                <img src="<?php echo htmlspecialchars($photo); ?>" class="album-img" alt="Film Scene">
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Awards Section -->
            <?php if (!empty($film['awards'])): ?>
                <div class="mt-5 bg-dark-glass p-4 rounded-4 border-start border-4 border-gold mb-4">
                    <h5 class="text-gold fw-bold mb-3 text-uppercase" style="letter-spacing: 1px;">
                        <i class="fas fa-trophy me-2"></i> Awards & Recognition
                    </h5>
                    <p class="fs-6 mb-0" style="color: #b0b5c0; line-height: 1.8;">
                        <?php echo nl2br(htmlspecialchars($film['awards'])); ?>
                    </p>
                </div>
            <?php endif; ?>
            
            <!-- Press Quotes Section -->
            <?php if (!empty($film['press_quotes'])): ?>
                <div class="mt-4 mb-5 p-4 rounded-4 bg-dark-glass border border-secondary">
                    <h5 class="text-white fw-bold mb-3 text-uppercase" style="letter-spacing: 1px;">
                        <i class="fas fa-newspaper me-2 text-info"></i> Press & Reviews
                    </h5>
                    <p class="fs-6 mb-0 fst-italic" style="color: #b0b5c0; line-height: 1.8; font-family: Georgia, serif;">
                        <?php echo nl2br(htmlspecialchars($film['press_quotes'])); ?>
                    </p>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>