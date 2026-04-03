<?php
// templates_print/print_footer.php
// Reusable print footer template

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

// Define footer image paths (can be overridden)
$footer_logo = isset($custom_footer_logo) ? $custom_footer_logo : imageToBase64('../assets/images/footer1.png');
$footer_logo2 = isset($custom_footer_logo2) ? $custom_footer_logo2 : imageToBase64('../assets/images/footer2.png');

// Optional custom footer text (can be overridden)
$footer_text = isset($footer_text) ? $footer_text : "HONOR. PATRIOTISM. DUTY.";
?>

<!-- Footer - This will appear on every printed page with 0.5in margin from bottom -->
<div class="footer report-footer-template" style="display: none;">
    <!-- This is a template - actual footer is built in the main function -->
</div>

<!-- Footer Left Logo -->
<div class="footer-left-template" style="display: none;">
    <?php if ($footer_logo): ?>
        <img src="<?php echo $footer_logo; ?>" alt="Footer Logo Left">
    <?php else: ?>
        <div style="width:70px; height:70px; border:1px solid #ccc; display:flex; align-items:center; justify-content:center; text-align:center; font-size:8pt;">
            FACES<br>DOLANBOT GOODS<br>GOVERNANCE
        </div>
    <?php endif; ?>
</div>

<!-- Footer Right Logo -->
<div class="footer-right-template" style="display: none;">
    <?php if ($footer_logo2): ?>
        <img src="<?php echo $footer_logo2; ?>" alt="Footer Logo Right">
    <?php else: ?>
        <div style="width:70px; height:70px; border:1px solid #ccc; display:flex; align-items:center; justify-content:center; text-align:center; font-size:8pt;">
            FACES<br>DOLANBOT GOODS<br>GOVERNANCE
        </div>
    <?php endif; ?>
</div>