<?php 
require_once '../includes/header.php';



$films = [];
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

    $stmt = $db->query("SELECT * FROM films ORDER BY year DESC, created_at DESC");
    if ($stmt) {
        $films = $stmt->fetchAll();
    }
}
?>

<section class="content"><div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold">Manage Films</h2>
        <a href="add.php" class="btn btn-gold"><i class="fas fa-plus me-2"></i> Add New Film</a>
    </div>

    <?php if($msg = getFlash('success')): ?>
        <div class="alert alert-success"><?php echo $msg; ?></div>
    <?php endif; ?>

    <div class="card card p-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Poster</th>
                        <th>Title</th>
                        <th>Director</th>
                        <th>Year</th>
                        <th>Genre</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($films)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No films found.</td></tr>
                    <?php else: foreach($films as $film): ?>
                    <tr>
                        <td><img src="<?php echo strpos($film['poster'], 'http') === 0 ? $film['poster'] : '../../assets/uploads/posters/'.$film['poster']; ?>" class="rounded" width="50" height="70" style="object-fit: cover;" onerror="this.src='../../assets/images/hero-bg.png'"></td>
                        <td class="fw-bold"><?php echo htmlspecialchars($film['title']); ?></td>
                        <td><?php echo htmlspecialchars($film['director']); ?></td>
                        <td><?php echo $film['year']; ?></td>
                        <td><span class="badge bg-secondary"><?php echo htmlspecialchars($film['genre']); ?></span></td>
                        <td>
                            <a href="edit.php?id=<?php echo $film['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                            <a href="delete.php?id=<?php echo $film['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this film?');"><i class="fas fa-trash"></i></a>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div></section>
<?php require_once '../includes/footer.php'; ?>
