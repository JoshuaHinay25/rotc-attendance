<?php
// print_qr.php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
requireAdminLogin();

// Get event ID
$event_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$type = isset($_GET['type']) ? $_GET['type'] : 'both'; // 'in', 'out', or 'both'

if (!$event_id) {
    header('Location: events.php');
    exit();
}

// Fetch event details
$stmt = $pdo->prepare("SELECT * FROM events WHERE id = ? AND deleted_at IS NULL");
$stmt->execute([$event_id]);
$event = $stmt->fetch();

if (!$event) {
    header('Location: events.php');
    exit();
}

// Define page title
$page_title = "Print QR Codes - " . htmlspecialchars($event['event_name']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>
    <link rel="stylesheet" href="../assets/css/print_styles.css">
    <style>
        body {
            margin: 0;
            padding: 0;
        }
        
        .print-container {
            max-width: 100%;
            margin: 0 auto;
            padding: 20px;
        }
        
        .event-info {
            background: #f8f9fa;
            border: 2px solid #333;
            padding: 15px;
            margin-bottom: 30px;
            text-align: center;
            font-size: 11pt;
            line-height: 1.4;
        }
        
        .event-info .event-name {
            font-size: 16pt;
            font-weight: bold;
            margin-bottom: 8px;
            line-height: 1.3;
            color: #000;
        }
        
        .event-info .event-details {
            display: flex;
            justify-content: center;
            gap: 25px;
            flex-wrap: wrap;
            line-height: 1.4;
            font-size: 10pt;
        }
        
        .qr-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 30px;
            justify-content: center;
            margin-bottom: 40px;
        }
        
        .qr-card {
            flex: 1 1 400px;
            min-width: 350px;
            max-width: 500px;
            border: 3px solid #000;
            padding: 30px;
            margin: 0 auto;
            page-break-inside: avoid;
            break-inside: avoid;
            text-align: center;
        }
        
        .qr-title {
            font-size: 18pt;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
            margin-bottom: 25px;
            padding-bottom: 10px;
            border-bottom: 2px solid #333;
            line-height: 1.3;
            letter-spacing: 1px;
        }
        
        .qr-title.in { color: #000; }
        .qr-title.out { color: #000; }
        
        .qr-image {
            text-align: center;
            margin: 20px 0;
        }
        
        .qr-image img {
            max-width: 350px;
            width: 100%;
            height: auto;
            border: 2px solid #333;
            padding: 15px;
            background: #fff;
        }
        
        .qr-subtitle {
            font-size: 12pt;
            margin-top: 20px;
            color: #333;
            font-weight: 600;
        }
        
        .instructions {
            margin-top: 20px;
            padding: 15px;
            background: #f9f9f9;
            border: 1px dashed #999;
            font-size: 9pt;
            color: #666;
            line-height: 1.5;
        }
        
        @media print {
            body {
                margin: 0;
                padding: 0;
            }
            
            .print-container {
                padding: 10mm;
            }
            
            .event-info {
                background: #f8f9fa;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
                border: 2px solid #000;
            }
            
            .qr-card {
                border: 3px solid #000;
                page-break-inside: avoid;
                break-inside: avoid;
            }
            
            .qr-image img {
                border: 2px solid #000;
            }
            
            /* Keep both QR codes on one page */
            .qr-grid {
                page-break-inside: avoid;
                break-inside: avoid;
            }
        }
        
        @media (orientation: portrait) {
            .qr-card {
                flex: 0 1 100%;
                max-width: 100%;
            }
            
            .qr-image img {
                max-width: 350px;
            }
        }
        
        @media (orientation: landscape) {
            .qr-grid {
                flex-direction: row;
            }
            
            .qr-card {
                flex: 0 1 calc(50% - 30px);
            }
            
            .qr-image img {
                max-width: 280px;
            }
        }
        
        /* Ensure both QR codes fit on one page when printing both */
        @media print {
            .qr-grid {
                display: flex;
                flex-direction: column;
                justify-content: center;
                align-items: center;
                gap: 8px;
            }
            
            .qr-card {
                flex: 0 1 auto;
                max-width: 90%;
                width: 100%;
                padding: 12px 20px;
                margin-bottom: 0;
            }
            
            .qr-title {
                font-size: 14pt;
                margin-bottom: 10px;
                padding-bottom: 6px;
            }
            
            .qr-image {
                margin: 10px 0;
            }
            
            .qr-image img {
                max-width: 350px;
                padding: 10px;
            }
            
            .qr-subtitle {
                font-size: 10pt;
                margin-top: 10px;
            }
            
            .event-info {
                padding: 10px;
                margin-bottom: 12px;
            }
            
            .event-info .event-name {
                font-size: 13pt;
                margin-bottom: 5px;
            }
            
            .event-info .event-details {
                font-size: 9pt;
                gap: 12px;
            }
        }
    </style>
</head>
<body>
    <div class="print-container">
        <!-- Print Controls (No Print) -->
        <div class="button-container no-print">
            <button onclick="window.print()" class="print-button">
                <span>🖨️</span> PRINT QR CODES
            </button>
            <a href="events.php?action=view_qr&id=<?php echo $event_id; ?>" class="back-button">
                <span>←</span> BACK TO QR VIEW
            </a>
        </div>

        <!-- Include Reusable Header -->
        <?php include '../templates_print/print_header.php'; ?>

        <!-- Event Information -->
        <div class="event-info">
            <div class="event-name"><?php echo strtoupper(htmlspecialchars($event['event_name'])); ?></div>
            <div class="event-details">
                <span><strong>Date:</strong> <?php echo date('F j, Y', strtotime($event['event_date'])); ?></span>
                <span><strong>Time:</strong> <?php echo date('g:i A', strtotime($event['start_time'])); ?> - <?php echo date('g:i A', strtotime($event['end_time'])); ?></span>
                <span><strong>Location:</strong> <?php echo htmlspecialchars($event['location']); ?></span>
            </div>
        </div>

        <!-- QR Codes Grid -->
        <div class="qr-grid">
            <?php if ($type === 'in' || $type === 'both'): ?>
                <?php if ($event['qr_in_path'] && file_exists('../assets/qrcodes/events/' . $event['qr_in_path'])): ?>
                <!-- Check-in QR Code -->
                <div class="qr-card">
                    <div class="qr-title in">✓ CHECK-IN QR CODE</div>
                    <div class="qr-image">
                        <img src="../assets/qrcodes/events/<?php echo htmlspecialchars($event['qr_in_path']); ?>" 
                             alt="Check-in QR Code">
                    </div>
                    <div class="qr-subtitle">Scan to record attendance entry</div>
                </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($type === 'out' || $type === 'both'): ?>
                <?php if ($event['qr_out_path'] && file_exists('../assets/qrcodes/events/' . $event['qr_out_path'])): ?>
                <!-- Check-out QR Code -->
                <div class="qr-card">
                    <div class="qr-title out">✗ CHECK-OUT QR CODE</div>
                    <div class="qr-image">
                        <img src="../assets/qrcodes/events/<?php echo htmlspecialchars($event['qr_out_path']); ?>" 
                             alt="Check-out QR Code">
                    </div>
                    <div class="qr-subtitle">Scan to record attendance exit</div>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Instructions (No Print) -->
        <div class="instructions no-print">
            <strong>📌 PRINTING INSTRUCTIONS:</strong><br>
            • Click the PRINT QR CODES button above<br>
            • Set orientation to <span id="orientation-suggestion">LANDSCAPE</span> for best results<br>
            • Enable "Background Graphics" in print settings<br>
            • Adjust scale to 100% for actual size
        </div>
    </div>

    <!-- Include Reusable Footer -->
    <?php include '../templates_print/print_footer.php'; ?>

    <script>
        // Auto-trigger print if specified
        window.onload = function() {
            <?php if (isset($_GET['auto_print']) && $_GET['auto_print'] == 1): ?>
            setTimeout(function() {
                window.print();
            }, 500);
            <?php endif; ?>
        }

        // Detect number of QR cards and suggest orientation
        document.addEventListener('DOMContentLoaded', function() {
            const qrCards = document.querySelectorAll('.qr-card');
            const orientationSpan = document.getElementById('orientation-suggestion');
            
            if (qrCards.length > 1) {
                orientationSpan.textContent = 'LANDSCAPE';
                orientationSpan.style.fontWeight = 'bold';
            } else {
                orientationSpan.textContent = 'PORTRAIT';
                orientationSpan.style.fontWeight = 'bold';
            }
        });

        // Optional: Add keyboard shortcut (Escape key) to go back
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                window.location.href = 'events.php?action=view_qr&id=<?php echo $event_id; ?>';
            }
        });
    </script>
</body>
</html>