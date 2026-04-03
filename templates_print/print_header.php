<?php
// templates/print_header.php
// Reusable print header template

// Function to convert image to base64 (if not already defined)
if (!function_exists('imageToBase64')) {
    function imageToBase64($path) {
        if (file_exists($path)) {
            $type = pathinfo($path, PATHINFO_EXTENSION);
            $data = file_get_contents($path);
            return 'data:image/' . $type . ';base64,' . base64_encode($data);
        }

        return false;
    }
}

// Define image paths (can be overridden)
$rescom_logo = isset($custom_rescom_logo) ? $custom_rescom_logo : imageToBase64('../assets/images/rescom.png');
$unit_logo = isset($custom_unit_logo) ? $custom_unit_logo : imageToBase64('../assets/images/unit_logo-removebg-preview.png');

// Optional custom header text (can be overridden)
$header_army_text = isset($header_army_text) ? $header_army_text : "ARMY 2040: WORLD-CLASS. MULTI-MISSION READY. CROSS-DOMAIN CAPABLE.";
$header_line1 = isset($header_line1) ? $header_line1 : "HEADQUARTERS";
$header_line2 = isset($header_line2) ? $header_line2 : "DEPARTMENT OF MILITARY SCIENCE AND TACTICS";
$header_line3 = isset($header_line3) ? $header_line3 : "BOHOL ISLAND STATE UNIVERSITY BALILIHAN CAMPUS ROTC UNIT";
$header_line4 = isset($header_line4) ? $header_line4 : "702ND (BOHOL) COMMUNITY DEFENSE CENTER, 7RCDG, RESCOM, PA";
$header_address = isset($header_address) ? $header_address : "Magsija, Balilihan, Bohol";
?>

<!-- Header with Logos -->
<div class="header">
    <!-- Left Logo (RESCOM) -->
    <div class="logo-left">
        <?php if ($rescom_logo): ?>
            <img src="<?php echo $rescom_logo; ?>" alt="RESCOM Logo">
        <?php else: ?>
            <div style="width:85px; height:85px; border:1px solid #ccc; display:flex; align-items:center; justify-content:center; text-align:center; font-size:9pt; line-height:1.2;">
                702nd<br>COMMUNITY<br>DEFENSE<br>CENTER
            </div>
        <?php endif; ?>
    </div>

    <!-- Center Text -->
    <div class="header-text">
        <div class="army2040"><?php echo $header_army_text; ?></div>
        <div class="line1"><?php echo $header_line1; ?></div>
        <div class="line3"><?php echo $header_line2; ?></div>
        <div class="line2"><?php echo $header_line3; ?></div>
        <div class="line4"><?php echo $header_line4; ?></div>
        <div class="address"><?php echo $header_address; ?></div>
    </div>

    <!-- Right Logo (Unit Logo) -->
    <div class="logo-right">
        <?php if ($unit_logo): ?>
            <img src="<?php echo $unit_logo; ?>" alt="Unit Logo">
        <?php else: ?>
            <div style="width:85px; height:85px; border:1px solid #ccc; display:flex; align-items:center; justify-content:center; text-align:center; font-size:9pt; line-height:1.2;">
                STATE<br>ROTCU<br>LOVE-SERVICE-JUSTICE
            </div>
        <?php endif; ?>
    </div>
</div>
