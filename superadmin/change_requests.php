<?php
// /cloudrx/superadmin/change_requests.php
include '_header.php'; // Includes database connection and session check

// Fetch pending change requests
$stmt = $pdo->prepare("
    SELECT cr.*, s.store_name 
    FROM change_requests cr
    JOIN stores s ON cr.store_id = s.id
    WHERE cr.status = 'Pending'
    ORDER BY cr.created_at DESC
");
$stmt->execute();
$change_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<h2 class="mb-4">Store Change Requests</h2>

<?php
// Display success or error messages from the session
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $type = $_SESSION['msg_type'] ?? 'info';
    echo "<div class='alert alert-{$type}'>{$message}</div>";
    unset($_SESSION['message']);
    unset($_SESSION['msg_type']);
}
?>

<div class="card">
    <div class="card-header">
        <h5 class="mb-0">Pending Requests</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th>Request ID</th>
                        <th>Store Name</th>
                        <th>Requested By</th>
                        <th>Field</th>
                        <th>Current Value</th>
                        <th>Requested New Value</th>
                        <th>Reason</th>
                        <th>Date Submitted</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($change_requests)): ?>
                        <tr><td colspan="9" class="text-center">No pending change requests.</td></tr>
                    <?php else: ?>
                        <?php foreach ($change_requests as $request): ?>
                        <tr>
                            <td><?= htmlspecialchars($request['id']) ?></td>
                            <td><?= htmlspecialchars($request['store_name']) ?></td>
                            <td><?= htmlspecialchars($request['user_name']) ?></td>
                            <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $request['field_name']))) ?></td>
                            <td><?= htmlspecialchars($request['current_value']) ?></td>
                            <td><strong><?= htmlspecialchars($request['requested_new_value']) ?></strong></td>
                            <td><?= nl2br(htmlspecialchars($request['reason'])) ?></td>
                            <td><?= date('d-M-Y H:i A', strtotime($request['created_at'])) ?></td>
                            <td>
                                <form action="_actions.php" method="POST" class="d-inline-block">
                                    <input type="hidden" name="action" value="approve_change_request">
                                    <input type="hidden" name="request_id" value="<?= $request['id'] ?>">
                                    <input type="hidden" name="store_id" value="<?= $request['store_id'] ?>">
                                    <input type="hidden" name="field_name" value="<?= $request['field_name'] ?>">
                                    <input type="hidden" name="new_value" value="<?= htmlspecialchars($request['requested_new_value']) ?>">
                                    <button type="submit" class="btn btn-sm btn-success" 
                                            onclick="return confirm('Are you sure you want to APPROVE this change request? This will update the store setting.')">
                                        Approve
                                    </button>
                                </form>
                                <form action="_actions.php" method="POST" class="d-inline-block ms-1">
                                    <input type="hidden" name="action" value="reject_change_request">
                                    <input type="hidden" name="request_id" value="<?= $request['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger" 
                                            onclick="return confirm('Are you sure you want to REJECT this change request?')">
                                        Reject
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '_footer.php'; ?>