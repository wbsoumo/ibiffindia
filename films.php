<?php 
$pageTitle = "Official Selection - Films";
require_once 'includes/header.php'; 
require_once 'includes/navbar.php'; 
require_once 'includes/db.php';

if ($db) {
    ensureFilmsSchema($db);
    ensureEditionsSchema($db);
}

// Get current year or default dynamically from DB + editions + baseline archive years
$yearData = getEditionYears($db, 'films');
$years = $yearData['years'];
$dbYears = $yearData['dbYears'];

$selectedYear = isset($_GET['year']) ? normalizeYear($_GET['year']) : (!empty($dbYears) ? $dbYears[0] : $years[0]);

// Count films per year
$yearCounts = [];
if ($db) {
    try {
        $cStmt = $db->query("SELECT year, COUNT(*) AS cnt FROM films GROUP BY year");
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

// Fetch Films from DB
$films = fetchByEditionYear($db, 'films', $selectedYear, 'is_featured DESC, created_at DESC');

$fallbackYear = null;
foreach ($dbYears as $dy) {
    if ($dy !== $selectedYear) {
        $fallbackYear = $dy;
        break;
    }
}

// Collect unique genres for filter chips
$genres = [];
foreach ($films as $f) {
    if (!empty($f['genre'])) {
        foreach (explode(',', $f['genre']) as $gPart) {
            $gClean = trim($gPart);
            if ($gClean !== '' && !in_array($gClean, $genres, true)) {
                $genres[] = $gClean;
            }
        }
    }
}
sort($genres);
?>

<!-- Page Header -->
<section class="page-hero-dark text-white">
    <div class="container text-center" data-aos="fade-up">
        <span class="badge bg-danger text-uppercase px-3 py-2 mb-3 fw-bold" style="letter-spacing: 2px;">Official Selection</span>
        <h1 class="fw-900 mb-3 text-uppercase"><?php echo htmlspecialchars(getSetting('films_page_title', 'OFFICIAL SELECTION')); ?></h1>
        <p class="lead opacity-75 mb-0 hero-subtitle-text"><?php echo htmlspecialchars(getSetting('films_page_subtitle', 'Discover the visionary cinematic works from across the globe.')); ?></p>
    </div>
</section>

<section class="inner-section bg-white text-black">
    <div class="container">
        <!-- Year Filter Pills -->
        <div class="year-filter d-flex justify-content-center flex-wrap gap-2 mb-4" data-aos="fade-up">
            <?php foreach($years as $year): 
                $cnt = $yearCounts[$year] ?? 0;
            ?>
                <a href="films.php?year=<?php echo $year; ?>" 
                   class="btn rounded-pill <?php echo ($selectedYear == $year) ? 'btn-red shadow-sm' : 'btn-outline-dark'; ?> px-3 px-md-4 fw-bold">
                    <?php echo $year; ?>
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

        <?php if (!empty($films)): ?>
        <!-- Search, Genre & Sort Toolbar -->
        <div class="films-toolbar bg-light border rounded-4 p-3 mb-4" data-aos="fade-up">
            <div class="row g-2 align-items-center">
                <div class="col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-muted"></i></span>
                        <input type="text" id="filmSearchInput" class="form-control border-start-0" placeholder="Search film title, director, language...">
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <select id="filmGenreSelect" class="form-select form-select-sm">
                        <option value="all">All Genres</option>
                        <?php foreach ($genres as $g): ?>
                            <option value="<?php echo htmlspecialchars(strtolower($g)); ?>"><?php echo htmlspecialchars($g); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <select id="filmSortSelect" class="form-select form-select-sm">
                        <option value="default">Sort: Featured / Latest</option>
                        <option value="rating">Sort: Top Rated</option>
                        <option value="title">Sort: Title (A–Z)</option>
                    </select>
                </div>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top small text-muted">
                <span id="filmCountText">Showing <strong><?php echo count($films); ?></strong> selection(s) for <?php echo $selectedYear; ?></span>
                <?php if (count($genres) > 1): ?>
                <div class="d-none d-lg-flex flex-wrap gap-1">
                    <button type="button" class="btn btn-xs btn-dark rounded-pill px-2 py-0 genre-chip active" data-genre="all">All</button>
                    <?php foreach (array_slice($genres, 0, 6) as $g): ?>
                        <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0 genre-chip" data-genre="<?php echo htmlspecialchars(strtolower($g)); ?>"><?php echo htmlspecialchars($g); ?></button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="row g-3 g-md-4 mt-1" id="filmsGrid">
            <?php if (empty($films)): ?>
                <div class="col-12 text-center py-5">
                    <div class="p-4 p-md-5 bg-light rounded-4 border">
                        <i class="fas fa-film fa-3x text-muted mb-3"></i>
                        <h4 class="text-muted">No films found for <?php echo $selectedYear; ?></h4>
                        <p class="text-muted mb-3">The selection for this edition is still in progress. Stay tuned!</p>
                        <?php if ($fallbackYear !== null): ?>
                            <a href="films.php?year=<?php echo $fallbackYear; ?>" class="btn btn-outline-red">View <?php echo $fallbackYear; ?> Selection</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: foreach($films as $idx => $film): 
                $posterUrl = empty($film['poster']) ? 'https://images.unsplash.com/photo-1485846234645-a62644f84728?q=80&w=800' : (strpos($film['poster'], 'http') === 0 ? $film['poster'] : 'assets/uploads/posters/' . $film['poster']);
                $filmTitle = !empty($film['title']) ? $film['title'] : 'Untitled Film';
                $filmDirector = $film['director'] ?? '';
                $ratingVal = !empty($film['rating_score']) ? floatval($film['rating_score']) : 0;
                $searchBlob = strtolower(trim(($film['title'] ?? '') . ' ' . ($film['director'] ?? '') . ' ' . ($film['genre'] ?? '') . ' ' . ($film['language'] ?? '') . ' ' . ($film['country'] ?? '')));
                $genreLower = strtolower($film['genre'] ?? '');
                $statusText = !empty($film['festival_status']) ? $film['festival_status'] : '';
                $isWinner = stripos($statusText, 'winner') !== false || !empty($film['awards']);
            ?>
            <div class="col-6 col-md-4 col-lg-3 film-grid-item"
                 data-search="<?php echo htmlspecialchars($searchBlob); ?>"
                 data-genre="<?php echo htmlspecialchars($genreLower); ?>"
                 data-rating="<?php echo $ratingVal; ?>"
                 data-title="<?php echo htmlspecialchars(strtolower($film['title'])); ?>"
                 data-index="<?php echo $idx; ?>"
                 data-aos="fade-up" data-aos-delay="<?php echo min(($idx % 4) * 60, 200); ?>">
                <a href="film-details.php?slug=<?php echo htmlspecialchars($film['slug']); ?>" class="text-decoration-none d-block h-100">
                    <div class="film-card-modern h-100 bg-white rounded-3 border shadow-sm overflow-hidden d-flex flex-column">
                        <div class="film-poster-box">
                            <img src="<?php echo htmlspecialchars($posterUrl); ?>" 
                                 loading="lazy"
                                 onerror="this.src='https://images.unsplash.com/photo-1485846234645-a62644f84728?q=80&w=800'" 
                                 alt="<?php echo htmlspecialchars($film['title']); ?>" class="img-fluid w-100">
                            
                            <!-- Top Badges -->
                            <?php if ($statusText !== ''): ?>
                                <span class="film-status-pill badge <?php echo $isWinner ? 'bg-warning text-dark' : 'bg-danger text-white'; ?>">
                                    <?php if ($isWinner): ?><i class="fas fa-award me-1"></i><?php endif; ?>
                                    <?php echo htmlspecialchars($statusText); ?>
                                </span>
                            <?php endif; ?>

                            <?php if ($ratingVal > 0): ?>
                                <span class="film-rating-pill badge bg-dark bg-opacity-75 text-warning">
                                    <i class="fas fa-star me-1"></i><?php echo number_format($ratingVal, 1); ?>
                                </span>
                            <?php endif; ?>

                            <!-- Bottom Poster Overlay -->
                            <div class="film-poster-overlay d-flex flex-column justify-content-end p-2 p-md-3">
                                <div class="d-flex flex-wrap gap-1 align-items-center">
                                    <?php if (!empty($film['genre'])): ?>
                                        <span class="badge bg-red text-white"><?php echo htmlspecialchars($film['genre']); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($film['duration'])): ?>
                                        <span class="badge bg-dark bg-opacity-75 text-light"><i class="far fa-clock me-1"></i><?php echo htmlspecialchars($film['duration']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Hover Play Icon -->
                            <div class="film-hover-play">
                                <i class="fas fa-play"></i>
                            </div>
                        </div>

                        <div class="film-meta p-2 p-md-3 flex-grow-1 d-flex flex-column justify-content-between">
                            <div>
                                <h6 class="text-navy mb-1 fw-900 text-uppercase text-truncate" style="letter-spacing: 0.4px;" title="<?php echo htmlspecialchars($filmTitle); ?>">
                                    <?php echo htmlspecialchars($filmTitle); ?>
                                </h6>
                                <?php if ($filmDirector !== ''): ?>
                                    <p class="text-muted small mb-1 fw-semibold text-truncate">DIR: <?php echo htmlspecialchars($filmDirector); ?></p>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($film['awards']) || !empty($film['language']) || !empty($film['country'])): ?>
                                <div class="pt-2 mt-1 border-top d-flex flex-wrap justify-content-between align-items-center gap-1" style="font-size: 0.72rem;">
                                    <span class="text-muted text-truncate">
                                        <?php echo htmlspecialchars(implode(' • ', array_filter([$film['language'] ?? '', $film['country'] ?? '']))); ?>
                                    </span>
                                    <?php if (!empty($film['awards'])): ?>
                                        <span class="text-warning fw-bold text-truncate" title="<?php echo htmlspecialchars($film['awards']); ?>">
                                            <i class="fas fa-trophy me-1"></i><?php echo htmlspecialchars($film['awards']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </a>
            </div>
            <?php endforeach; endif; ?>
        </div>

        <div id="noFilterMatches" class="text-center py-5 d-none">
            <i class="fas fa-search fa-2x text-muted mb-2"></i>
            <h5 class="text-muted">No films match your search/filter</h5>
        </div>
    </div>
</section>

<style>
.btn-outline-red {
    border: 2px solid var(--primary-red);
    color: var(--primary-red);
    font-weight: 700;
}
.btn-outline-red:hover {
    background: var(--primary-red);
    color: #fff;
}
.film-card-modern {
    transition: transform 0.35s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.35s ease, border-color 0.35s ease;
    border-color: rgba(3, 27, 51, 0.08) !important;
}
.film-card-modern:hover {
    transform: translateY(-7px);
    box-shadow: 0 18px 36px rgba(3, 27, 51, 0.14) !important;
    border-color: var(--primary-red) !important;
}
.film-poster-box {
    position: relative;
    aspect-ratio: 2 / 3;
    overflow: hidden;
    background: #0a101a;
}
.film-poster-box img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.6s cubic-bezier(0.16, 1, 0.3, 1);
}
.film-card-modern:hover .film-poster-box img {
    transform: scale(1.07);
}
.film-status-pill {
    position: absolute;
    top: 10px;
    left: 10px;
    z-index: 2;
    font-size: 0.65rem;
    letter-spacing: 0.4px;
    box-shadow: 0 4px 10px rgba(0,0,0,0.3);
}
.film-rating-pill {
    position: absolute;
    top: 10px;
    right: 10px;
    z-index: 2;
    font-size: 0.72rem;
    backdrop-filter: blur(6px);
}
.film-poster-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(to top, rgba(5, 10, 18, 0.88) 0%, rgba(5, 10, 18, 0.15) 45%, transparent 100%);
    z-index: 1;
}
.film-hover-play {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%) scale(0.7);
    width: 52px;
    height: 52px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.94);
    color: var(--primary-red);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.15rem;
    opacity: 0;
    z-index: 3;
    transition: all 0.35s cubic-bezier(0.16, 1, 0.3, 1);
    box-shadow: 0 8px 25px rgba(214, 0, 0, 0.35);
}
.film-card-modern:hover .film-hover-play {
    opacity: 1;
    transform: translate(-50%, -50%) scale(1);
}
.btn-xs {
    font-size: 0.72rem;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var searchInput = document.getElementById('filmSearchInput');
    var genreSelect = document.getElementById('filmGenreSelect');
    var sortSelect = document.getElementById('filmSortSelect');
    var grid = document.getElementById('filmsGrid');
    var countText = document.getElementById('filmCountText');
    var noMatch = document.getElementById('noFilterMatches');
    var chips = document.querySelectorAll('.genre-chip');

    if (!grid) return;
    var items = Array.from(grid.querySelectorAll('.film-grid-item'));

    function applyFiltersAndSort() {
        var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
        var genre = genreSelect ? genreSelect.value : 'all';
        var sortBy = sortSelect ? sortSelect.value : 'default';

        items.sort(function(a, b) {
            if (sortBy === 'rating') {
                return parseFloat(b.getAttribute('data-rating')) - parseFloat(a.getAttribute('data-rating'));
            }
            if (sortBy === 'title') {
                return a.getAttribute('data-title').localeCompare(b.getAttribute('data-title'));
            }
            return parseInt(a.getAttribute('data-index'), 10) - parseInt(b.getAttribute('data-index'), 10);
        });

        var visibleCount = 0;
        items.forEach(function(item) {
            grid.appendChild(item);
            var matchSearch = q === '' || item.getAttribute('data-search').indexOf(q) !== -1;
            var matchGenre = genre === 'all' || item.getAttribute('data-genre').indexOf(genre) !== -1;
            if (matchSearch && matchGenre) {
                item.classList.remove('d-none');
                visibleCount++;
            } else {
                item.classList.add('d-none');
            }
        });

        if (countText) {
            countText.innerHTML = 'Showing <strong>' + visibleCount + '</strong> selection(s) for <?php echo $selectedYear; ?>';
        }
        if (noMatch) {
            noMatch.classList.toggle('d-none', visibleCount > 0);
        }
    }

    if (searchInput) searchInput.addEventListener('input', applyFiltersAndSort);
    if (genreSelect) genreSelect.addEventListener('change', function() {
        chips.forEach(function(c) {
            var active = c.getAttribute('data-genre') === genreSelect.value;
            c.classList.toggle('active', active);
            c.classList.toggle('btn-dark', active);
            c.classList.toggle('btn-outline-secondary', !active);
        });
        applyFiltersAndSort();
    });
    if (sortSelect) sortSelect.addEventListener('change', applyFiltersAndSort);

    chips.forEach(function(chip) {
        chip.addEventListener('click', function() {
            var val = chip.getAttribute('data-genre');
            if (genreSelect) genreSelect.value = val;
            chips.forEach(function(c) {
                var active = c === chip;
                c.classList.toggle('active', active);
                c.classList.toggle('btn-dark', active);
                c.classList.toggle('btn-outline-secondary', !active);
            });
            applyFiltersAndSort();
        });
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>
