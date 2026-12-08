<?php 
require_once '../includes/header.php';

if ($db) {
    ensureFilmsSchema($db);
}

// Quick toggle featured
if (isset($_GET['toggle_featured']) && $db) {
    $fid = intval($_GET['toggle_featured']);
    $stmtToggle = $db->prepare("UPDATE films SET is_featured = IF(is_featured = 1, 0, 1) WHERE id = ?");
    $stmtToggle->execute([$fid]);
    setFlash('success', 'Film featured status updated.');
    redirect('index.php');
}

$filterYear = isset($_GET['year']) && $_GET['year'] !== '' ? normalizeYear($_GET['year']) : 0;
$filterGenre = isset($_GET['genre']) ? sanitize($_GET['genre']) : '';
$searchQuery = isset($_GET['q']) ? trim($_GET['q']) : '';

$films = [];
$availableYears = [];
$availableGenres = [];

if ($db) {
    try {
        $countStmt = $db->query("SELECT COUNT(*) FROM films");
        if ($countStmt && (int)$countStmt->fetchColumn() === 0) {
            $defaultFilms = [
                [
                    'title' => 'The Last Frame',
                    'slug' => 'the-last-frame',
                    'director' => 'Alexander Wright',
                    'year' => 2026,
                    'genre' => 'Drama',
                    'duration' => '22 mins',
                    'synopsis' => 'A poignant exploration of memories captured in the final frame.',
                    'poster' => 'https://images.unsplash.com/photo-1485846234645-a62644f84728?q=80&w=800',
                    'rating_score' => 8.5
                ],
                [
                    'title' => 'Urban Pulse',
                    'slug' => 'urban-pulse',
                    'director' => 'Maya Lin',
                    'year' => 2026,
                    'genre' => 'Documentary',
                    'duration' => '45 mins',
                    'synopsis' => 'The rhythmic heartbeat of modern metropolitan life documented through unfiltered reality.',
                    'poster' => 'https://images.unsplash.com/photo-1536440136628-849c177e76a1?q=80&w=800',
                    'rating_score' => 8.2
                ],
                [
                    'title' => 'Silent Echoes',
                    'slug' => 'silent-echoes',
                    'director' => 'Devraj Mukherjee',
                    'year' => 2026,
                    'genre' => 'Short Film',
                    'duration' => '18 mins',
                    'synopsis' => 'An acoustic journey exploring unsung voices echoing across borders.',
                    'poster' => 'https://images.unsplash.com/photo-1478720568477-152d9b164e26?q=80&w=800',
                    'rating_score' => 8.9
                ],
                [
                    'title' => 'Neon Rhythms',
                    'slug' => 'neon-rhythms',
                    'director' => 'Tariq Ahmed',
                    'year' => 2026,
                    'genre' => 'Music Video',
                    'duration' => '6 mins',
                    'synopsis' => 'Vibrant synthwave aesthetic merging traditional rhythms with futuristic soundscapes.',
                    'poster' => 'https://images.unsplash.com/photo-1514525253361-bee8718a300a?q=80&w=800',
                    'rating_score' => 7.8
                ]
            ];
            $seedStmt = $db->prepare("INSERT INTO films (title, slug, director, year, genre, duration, synopsis, poster, rating_score) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($defaultFilms as $df) {
                $seedStmt->execute([
                    $df['title'], $df['slug'], $df['director'], $df['year'],
                    $df['genre'], $df['duration'], $df['synopsis'], $df['poster'], $df['rating_score']
                ]);
            }
        }
    } catch (Exception $e) {}

    $availableYears = $db->query("SELECT DISTINCT year FROM films WHERE year > 0 ORDER BY year DESC")->fetchAll(PDO::FETCH_COLUMN);
    $availableGenres = $db->query("SELECT DISTINCT genre FROM films WHERE genre IS NOT NULL AND genre != '' ORDER BY genre ASC")->fetchAll(PDO::FETCH_COLUMN);

    $where = [];
    $params = [];
    if ($filterYear > 0) {
        $where[] = "year = ?";
        $params[] = $filterYear;
    }
    if ($filterGenre !== '') {
        $where[] = "genre = ?";
        $params[] = $filterGenre;
    }
    if ($searchQuery !== '') {
        $where[] = "(title LIKE ? OR director LIKE ?)";
        $params[] = '%' . $searchQuery . '%';
        $params[] = '%' . $searchQuery . '%';
    }

    $sql = "SELECT * FROM films";
    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    $sql .= " ORDER BY year DESC, created_at DESC";

    $stmt = $db->prepare($sql);
    if ($stmt && $stmt->execute($params)) {
        $films = $stmt->fetchAll();
    }
}
?>

<div class="content-header">
  <div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
        <div>
            <h1 class="m-0 text-dark font-weight-bold"><i class="fas fa-film text-warning mr-2"></i>Manage Films</h1>
            <small class="text-muted">Showing <?php echo count($films); ?> film(s)</small>
        </div>
        <a href="add.php" class="btn btn-gold"><i class="fas fa-plus mr-2"></i> Add New Film</a>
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
                    <label class="small font-weight-bold text-muted mb-1">Genre</label>
                    <select name="genre" class="form-control form-control-sm">
                        <option value="">All Genres</option>
                        <?php foreach ($availableGenres as $g): ?>
                            <option value="<?php echo htmlspecialchars($g); ?>" <?php echo ($filterGenre === $g) ? 'selected' : ''; ?>><?php echo htmlspecialchars($g); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1">Search Title or Director</label>
                    <input type="text" name="q" class="form-control form-control-sm" value="<?php echo htmlspecialchars($searchQuery); ?>" placeholder="Search films...">
                </div>
                <div class="col-md-2 d-flex">
                    <button type="submit" class="btn btn-dark btn-sm mr-1 flex-grow-1"><i class="fas fa-filter mr-1"></i> Filter</button>
                    <a href="index.php" class="btn btn-outline-secondary btn-sm" title="Reset"><i class="fas fa-undo"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0 p-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Poster</th>
                        <th>Title &amp; Status</th>
                        <th>Director</th>
                        <th>Year</th>
                        <th>Genre</th>
                        <th>Featured</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($films)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-5">No films found matching your criteria.</td></tr>
                    <?php else: foreach($films as $film): 
                        $thumbSrc = empty($film['poster']) ? '../../assets/images/hero-bg.png' : (strpos($film['poster'], 'http') === 0 ? $film['poster'] : '../../assets/uploads/posters/' . $film['poster']);
                    ?>
                    <tr>
                        <td><img src="<?php echo htmlspecialchars($thumbSrc); ?>" class="rounded" width="48" height="68" style="object-fit: cover;" onerror="this.src='../../assets/images/hero-bg.png'"></td>
                        <td>
                            <div class="font-weight-bold"><?php echo htmlspecialchars(!empty($film['title']) ? $film['title'] : 'Untitled Film'); ?></div>
                            <?php if (!empty($film['festival_status'])): ?>
                                <span class="badge badge-light border text-dark small"><?php echo htmlspecialchars($film['festival_status']); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($film['awards'])): ?>
                                <span class="badge badge-warning text-dark small"><i class="fas fa-trophy mr-1"></i><?php echo htmlspecialchars($film['awards']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars(!empty($film['director']) ? $film['director'] : '—'); ?></td>
                        <td><span class="badge badge-dark"><?php echo $film['year']; ?></span></td>
                        <td><?php if (!empty($film['genre'])): ?><span class="badge badge-secondary"><?php echo htmlspecialchars($film['genre']); ?></span><?php else: ?><span class="text-muted small">—</span><?php endif; ?></td>
                        <td>
                            <a href="index.php?toggle_featured=<?php echo $film['id']; ?>" class="btn btn-xs <?php echo !empty($film['is_featured']) ? 'btn-warning' : 'btn-outline-secondary'; ?>" title="Toggle Featured on Homepage">
                                <i class="fas fa-star"></i>
                            </a>
                        </td>
                        <td>
                            <a href="edit.php?id=<?php echo $film['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fas fa-edit"></i></a>
                            <a href="delete.php?id=<?php echo $film['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this film?');" title="Delete"><i class="fas fa-trash"></i></a>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div></section>
<?php require_once '../includes/footer.php'; ?>
