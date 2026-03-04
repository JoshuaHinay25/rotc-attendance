<?php
// get_excuse_details.php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
requireAdminLogin();

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$id) {
    echo '<div class="text-center py-8 text-red-600">Invalid excuse ID</div>';
    exit;
}

try {
    // Check if admin_accounts table exists, if not, use a different approach
    $admin_table_exists = false;
    try {
        $check = $pdo->query("SHOW TABLES LIKE 'admin_accounts'");
        $admin_table_exists = $check->rowCount() > 0;
    } catch (Exception $e) {
        $admin_table_exists = false;
    }

    if ($admin_table_exists) {
        // If admin_accounts table exists, use it
        $stmt = $pdo->prepare("
            SELECT 
                ce.*, 
                ca.first_name, ca.last_name, ca.middle_name, ca.username,
                ca.platoon, ca.company, ca.course,
                e.event_name, e.event_date,
                a.username as reviewer_name
            FROM cadet_excuses ce
            JOIN cadet_accounts ca ON ce.cadet_id = ca.id
            LEFT JOIN events e ON ce.event_id = e.id
            LEFT JOIN admin_accounts a ON ce.reviewed_by = a.id
            WHERE ce.id = ?
        ");
    } else {
        // If admin_accounts table doesn't exist, don't join with it
        $stmt = $pdo->prepare("
            SELECT 
                ce.*, 
                ca.first_name, ca.last_name, ca.middle_name, ca.username,
                ca.platoon, ca.company, ca.course,
                e.event_name, e.event_date
            FROM cadet_excuses ce
            JOIN cadet_accounts ca ON ce.cadet_id = ca.id
            LEFT JOIN events e ON ce.event_id = e.id
            WHERE ce.id = ?
        ");
    }
    
    $stmt->execute([$id]);
    $excuse = $stmt->fetch();

    if (!$excuse) {
        echo '<div class="text-center py-8 text-red-600">Excuse not found</div>';
        exit;
    }

    // Parse attachments
    $attachments = [];
    if (!empty($excuse['attachment_path'])) {
        $decoded = json_decode($excuse['attachment_path'], true);
        if (is_array($decoded)) {
            $attachments = $decoded;
        } elseif (is_string($excuse['attachment_path']) && $excuse['attachment_path'] !== 'null' && $excuse['attachment_path'] !== '') {
            $attachments = [$excuse['attachment_path']];
        }
    }
    ?>
    
    <div class="space-y-6">
        <!-- Cadet Information -->
        <div class="bg-gray-50 rounded-xl p-4">
            <h4 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
                <i class="fas fa-user-graduate text-[#1e3a5f]"></i>
                Cadet Information
            </h4>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="text-xs text-gray-500">Full Name</p>
                    <p class="font-medium"><?php echo htmlspecialchars($excuse['first_name'] . ' ' . $excuse['last_name'] . (isset($excuse['middle_name']) && $excuse['middle_name'] ? ' ' . $excuse['middle_name'] : '')); ?></p>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Username</p>
                    <p class="font-medium">@<?php echo htmlspecialchars($excuse['username']); ?></p>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Company</p>
                    <p class="font-medium"><?php echo htmlspecialchars($excuse['company'] ?? 'N/A'); ?></p>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Platoon</p>
                    <p class="font-medium"><?php echo htmlspecialchars($excuse['platoon'] ?? 'N/A'); ?></p>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Course</p>
                    <p class="font-medium"><?php echo htmlspecialchars($excuse['course'] ?? 'N/A'); ?></p>
                </div>
            </div>
        </div>

        <!-- Excuse Details -->
        <div class="bg-gray-50 rounded-xl p-4">
            <h4 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
                <i class="fas fa-file-alt text-[#1e3a5f]"></i>
                Excuse Details
            </h4>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="text-xs text-gray-500">Excuse Type</p>
                    <p class="font-medium"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $excuse['excuse_type']))); ?></p>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Status</p>
                    <span class="status-badge status-<?php echo $excuse['status']; ?> mt-1">
                        <?php echo ucfirst($excuse['status']); ?>
                    </span>
                </div>
                <?php if (!empty($excuse['event_name'])): ?>
                <div class="col-span-2">
                    <p class="text-xs text-gray-500">Related Event</p>
                    <p class="font-medium"><?php echo htmlspecialchars($excuse['event_name']); ?> 
                    <?php if (!empty($excuse['event_date'])): ?>
                        (<?php echo date('M d, Y', strtotime($excuse['event_date'])); ?>)
                    <?php endif; ?>
                    </p>
                </div>
                <?php endif; ?>
                <div class="col-span-2">
                    <p class="text-xs text-gray-500">Reason</p>
                    <p class="text-sm bg-white p-3 rounded-lg border border-gray-200 mt-1"><?php echo nl2br(htmlspecialchars($excuse['reason'])); ?></p>
                </div>
            </div>
        </div>

        <!-- Dates -->
        <div class="bg-gray-50 rounded-xl p-4">
            <h4 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
                <i class="fas fa-clock text-[#1e3a5f]"></i>
                Timeline
            </h4>
            <div class="grid grid-cols-3 gap-4">
                <div>
                    <p class="text-xs text-gray-500">Filed On</p>
                    <p class="font-medium"><?php echo date('M d, Y', strtotime($excuse['created_at'])); ?></p>
                    <p class="text-xs text-gray-500"><?php echo date('h:i A', strtotime($excuse['created_at'])); ?></p>
                </div>
                <?php if (!empty($excuse['reviewed_at'])): ?>
                <div>
                    <p class="text-xs text-gray-500">Reviewed On</p>
                    <p class="font-medium"><?php echo date('M d, Y', strtotime($excuse['reviewed_at'])); ?></p>
                    <p class="text-xs text-gray-500"><?php echo date('h:i A', strtotime($excuse['reviewed_at'])); ?></p>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Reviewed By</p>
                    <p class="font-medium"><?php echo htmlspecialchars($excuse['reviewer_name'] ?? 'Admin'); ?></p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Remarks -->
        <?php if (!empty($excuse['remarks'])): ?>
        <div class="bg-gray-50 rounded-xl p-4">
            <h4 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
                <i class="fas fa-comment text-[#1e3a5f]"></i>
                Admin Remarks
            </h4>
            <p class="text-sm bg-white p-3 rounded-lg border border-gray-200"><?php echo nl2br(htmlspecialchars($excuse['remarks'])); ?></p>
        </div>
        <?php endif; ?>

        <!-- Attachments -->
        <?php if (!empty($attachments)): ?>
        <div class="bg-gray-50 rounded-xl p-4">
            <h4 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
                <i class="fas fa-paperclip text-[#1e3a5f]"></i>
                Attachments (<?php echo count($attachments); ?>)
            </h4>
            <div class="grid grid-cols-3 gap-3">
                <?php foreach ($attachments as $attachment): 
                    $file_ext = strtolower(pathinfo($attachment, PATHINFO_EXTENSION));
                    $is_image = in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                ?>
                    <div class="border border-gray-200 rounded-lg overflow-hidden bg-white cursor-pointer hover:shadow-md transition-all"
                         onclick="viewAttachment('../../uploads/excuses/<?php echo $attachment; ?>', '<?php echo htmlspecialchars($excuse['first_name'] . ' ' . $excuse['last_name']); ?>')">
                        <?php if ($is_image): ?>
                            <img src="../../uploads/excuses/<?php echo $attachment; ?>" alt="Attachment" class="w-full h-32 object-cover">
                        <?php else: ?>
                            <div class="h-32 bg-gray-100 flex items-center justify-center">
                                <i class="fas fa-file text-3xl text-gray-400"></i>
                            </div>
                        <?php endif; ?>
                        <div class="p-2 text-xs text-gray-600 truncate"><?php echo $attachment; ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="bg-gray-50 rounded-xl p-4">
            <p class="text-sm text-gray-500 text-center py-4">No attachments for this excuse request.</p>
        </div>
        <?php endif; ?>
    </div>
    
<?php
} catch (Exception $e) {
    echo '<div class="text-center py-8 text-red-600">Error loading details: ' . htmlspecialchars($e->getMessage()) . '</div>';
}
?>