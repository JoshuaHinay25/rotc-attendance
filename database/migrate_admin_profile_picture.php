<?php
// migrate_admin_profile_picture.php
// Run this file once to add the profile_picture column to admins table

require_once '../config/database.php';

try {
    // Check if column already exists
    $stmt = $pdo->query("SHOW COLUMNS FROM admins LIKE 'profile_picture'");
    $column_exists = $stmt->fetch();
    
    if (!$column_exists) {
        // Add profile_picture column
        $pdo->exec("ALTER TABLE admins ADD COLUMN profile_picture VARCHAR(255) NULL AFTER full_name");
        echo "✓ Successfully added profile_picture column to admins table\n";
    } else {
        echo "✓ profile_picture column already exists in admins table\n";
    }
    
    // Create uploads directory if it doesn't exist
    $upload_dir = '../uploads/profile_images/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0755, true);
        echo "✓ Created uploads/profile_images/ directory\n";
    } else {
        echo "✓ uploads/profile_images/ directory already exists\n";
    }
    
    // Create .htaccess for security
    $htaccess_content = "# Prevent PHP execution in uploads directory\n";
    $htaccess_content .= "php_flag engine off\n";
    $htaccess_content .= "AddType text/plain .php .php3 .php4 .php5 .phtml\n";
    
    file_put_contents($upload_dir . '.htaccess', $htaccess_content);
    echo "✓ Created .htaccess for security\n";
    
    echo "\n✅ Migration completed successfully!\n";
    echo "You can now upload profile pictures for administrators.\n";
    
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
