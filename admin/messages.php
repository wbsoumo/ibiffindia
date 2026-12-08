<?php 
require_once 'includes/header.php';

if ($db) {
    // Handle status update
    if (isset($_GET['mark']) && isset($_GET['id'])) {
        $status = $_GET['mark'];
        $id = intval($_GET['id']);
        if (in_array($status, ['unread', 'read', 'replied'], true)) {
            $stmtUpd = $db->prepare("UPDATE contact_messages SET status = ? WHERE id = ?");
            $stmtUpd->execute([$status, $id]);
            setFlash('success', "Message marked as {$status}.");
            redirect('messages.php');
        }
    }
    // Handle delete
    if (isset($_GET['delete'])) {
        $id = intval($_GET['delete']);
        $db->prepare("DELETE FROM contact_messages WHERE id = ?")->execute([$id]);
        setFlash('success', 'Message deleted.');
        redirect('messages.php');
    }
}

$messages = $db ? $db->query("SELECT * FROM contact_messages ORDER BY created_at DESC")->fetchAll() : [];
?>

<div class="content-header">
  <div class="container-fluid">
    <h1 class="m-0 text-dark font-weight-bold"><i class="fas fa-envelope text-warning mr-2"></i>Contact Messages</h1>
    <small class="text-muted">View, mark status, reply, and manage inquiries from website visitors.</small>
  </div>
</div>

<section class="content"><div class="container-fluid">
    <?php if($msg = getFlash('success')): ?>
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <i class="fas fa-check-circle mr-1"></i> <?php echo htmlspecialchars($msg); ?>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th>Date</th>
                            <th>Sender</th>
                            <th>Subject</th>
                            <th>Status</th>
                            <th>Message</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($messages)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">No messages yet.</td>
                            </tr>
                        <?php else: foreach($messages as $msg): 
                            $st = $msg['status'] ?? 'unread';
                            $badgeClass = $st === 'replied' ? 'badge-success' : ($st === 'read' ? 'badge-secondary' : 'badge-danger');
                        ?>
                            <tr class="<?php echo $st === 'unread' ? 'font-weight-bold' : ''; ?>">
                                <td class="small text-muted"><?php echo formatDate($msg['created_at'], "d M, H:i"); ?></td>
                                <td>
                                    <div><?php echo htmlspecialchars($msg['name']); ?></div>
                                    <small class="text-muted"><?php echo htmlspecialchars($msg['email']); ?></small>
                                </td>
                                <td><span class="badge bg-gold text-dark"><?php echo htmlspecialchars($msg['subject']); ?></span></td>
                                <td><span class="badge <?php echo $badgeClass; ?> text-uppercase"><?php echo htmlspecialchars($st); ?></span></td>
                                <td><div class="small text-truncate" style="max-width: 260px;"><?php echo htmlspecialchars($msg['message']); ?></div></td>
                                <td class="text-right text-nowrap">
                                    <button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#msgModal<?php echo $msg['id']; ?>" title="View"><i class="fas fa-eye"></i></button>
                                    <?php if ($st !== 'read'): ?>
                                        <a href="messages.php?mark=read&id=<?php echo $msg['id']; ?>" class="btn btn-sm btn-outline-secondary" title="Mark Read"><i class="fas fa-check"></i></a>
                                    <?php endif; ?>
                                    <?php if ($st !== 'replied'): ?>
                                        <a href="messages.php?mark=replied&id=<?php echo $msg['id']; ?>" class="btn btn-sm btn-outline-success" title="Mark Replied"><i class="fas fa-reply"></i></a>
                                    <?php endif; ?>
                                    <a href="messages.php?delete=<?php echo $msg['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this message?');" title="Delete"><i class="fas fa-trash"></i></a>
                                </td>
                            </tr>
                            
                            <!-- Message View Modal (Bootstrap 4) -->
                            <div class="modal fade" id="msgModal<?php echo $msg['id']; ?>" tabindex="-1" role="dialog">
                                <div class="modal-dialog" role="document">
                                    <div class="modal-content border-0 shadow">
                                        <div class="modal-header">
                                            <h5 class="modal-title font-weight-bold">Message from <?php echo htmlspecialchars($msg['name']); ?></h5>
                                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                <span aria-hidden="true">&times;</span>
                                            </button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <small class="text-muted text-uppercase font-weight-bold d-block">Subject</small>
                                                <div class="font-weight-bold"><?php echo htmlspecialchars($msg['subject']); ?></div>
                                            </div>
                                            <div class="mb-3">
                                                <small class="text-muted text-uppercase font-weight-bold d-block">Email</small>
                                                <div class="text-primary"><?php echo htmlspecialchars($msg['email']); ?></div>
                                            </div>
                                            <div class="mb-0">
                                                <small class="text-muted text-uppercase font-weight-bold d-block mb-1">Message</small>
                                                <div class="bg-light p-3 rounded"><?php echo nl2br(htmlspecialchars($msg['message'])); ?></div>
                                            </div>
                                        </div>
                                        <div class="modal-footer justify-content-between">
                                            <a href="messages.php?mark=replied&id=<?php echo $msg['id']; ?>" class="btn btn-outline-success">Mark Replied</a>
                                            <a href="mailto:<?php echo htmlspecialchars($msg['email']); ?>" class="btn btn-gold">Reply via Email</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div></section>
<?php require_once 'includes/footer.php'; ?>
