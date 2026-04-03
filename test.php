<?php
// page2.php
include 'templates_print/print_footer.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>ROTC Page 2</title>

<style>
* { box-sizing: border-box; }

body {
  margin: 0;
  padding: 12px;
  font-family: Arial, sans-serif;
  background: #dcdcdc;
}

/* PRINT BUTTON */
.print-btn {
  position: fixed;
  top: 15px;
  right: 20px;
  background: #000;
  color: #fff;
  border: none;
  padding: 10px 16px;
  font-size: 13px;
  cursor: pointer;
  z-index: 999;
  border-radius: 4px;
}

.print-btn:hover {
  background: #333;
}

/* PAGE */
.page {
  width: 740px;
  margin: 0 auto;
  background: #efefef;
  padding: 10px 20px 110px;
}

/* TITLE */
.title {
  text-align: center;
  font-size: 12px;
  font-weight: bold;
  color: #7a7a7a;
  margin-bottom: 12px;
}

/* TABLES */
.top-section {
  display: flex;
  justify-content: space-between;
  margin-bottom: 35px;
}

table {
  border-collapse: collapse;
  font-size: 12px;
}

.mini-table {
  width: 300px;
}

.mini-table th,
.mini-table td {
  border: 1px solid #333;
  padding: 2px 6px;
  height: 16px;
}

.section-title {
  text-align: center;
  font-weight: bold;
  font-size: 13px;
  margin-bottom: 6px;
}

.offense-table {
  width: 100%;
}

.offense-table th,
.offense-table td {
  border: 1px solid #333;
  font-size: 12px;
  height: 16px;
}

.offense-table td.left {
  text-align: left;
  padding-left: 6px;
}

/* SIGNATURE */
.signatures {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 60px 100px;
  margin-top: 60px;
}

.sig-label {
  margin-bottom: 25px;
  font-size: 12px;
}

.sig-name {
  font-weight: bold;
  text-transform: uppercase;
  text-decoration: underline;
  font-size: 12px;
}

.sig-normal {
  text-transform: none;
  font-weight: normal;
}

/* PRINT SETTINGS */
@media print {
  body {
    background: #fff;
    padding: 0;
  }

  .print-btn {
    display: none; /* hide button when printing */
  }

  .page {
    width: 100%;
  }

  @page {
    size: A4 portrait;
    margin: 10mm;
  }
}
</style>
</head>

<body>

<!-- PRINT BUTTON -->
<button class="print-btn" onclick="printPage()">🖨 Print</button>

<script>
function printPage() {
  window.print();
}
</script>

<div class="page">

  <div class="title">
    ARMY 2040: WORLD-CLASS, MULTI-MISSION READY, CROSS-DOMAIN CAPABLE
  </div>

  <div class="top-section">

    <table class="mini-table">
      <tr><th>GRADED TEST</th><th>SCORE</th></tr>
      <tr><td>Pre-Lim</td><td></td></tr>
      <tr><td>Mid-Term</td><td></td></tr>
      <tr><td>Final</td><td></td></tr>
      <tr><td>TOTAL</td><td></td></tr>
      <tr><td>Relative Weight</td><td></td></tr>
      <tr><td>Civic Projects Involvement</td><td></td></tr>
    </table>

    <table class="mini-table">
      <tr><th>COMPUTATION OF GRADES</th><th>POINTS EARNED</th></tr>
      <tr><td>Attendance (30%)</td><td></td></tr>
      <tr><td>Conduct /Aptitude (30%)</td><td></td></tr>
      <tr><td>Written Examination (40%)</td><td></td></tr>
      <tr><td>TOTAL 100%</td><td></td></tr>
      <tr><td><b>FINAL GRADE</b></td><td></td></tr>
    </table>

  </div>

  <div class="section-title">TABLE OFFENSES AND DEMERITS</div>

  <table class="offense-table">
    <tr>
      <th style="width:60px;">Code</th>
      <th>Nature of Offense</th>
      <th colspan="4">Penalty</th>
    </tr>
    <tr>
      <th></th><th></th>
      <th>1st</th><th>2nd</th><th>3rd</th><th>4th</th>
    </tr>

    <?php
    $offenses = [
      "Reporting late during formation",
      "Non-wearing of school ID",
      "Unprescribed Uniform",
      "Unprescribed Haircut",
      "Improper footwear",
      "Wearing cap",
      "Wearing Earing (s)",
      "Abusive Behavior Against the designated Leader",
      "Cheating during examination",
      "Lending School ID",
      "Entering the Formation under the influence of liquor",
      "Signing of attendance ahead of time",
      "Making cat colts during formation",
      "Using Cellphone during lectures",
      "Signing attendance of another students",
      "Misbehavior during formation",
      "Escape during formation"
    ];

    foreach ($offenses as $i => $off) {
      echo "<tr>
        <td>" . str_pad($i+1,2,'0',STR_PAD_LEFT) . "</td>
        <td class='left'>$off</td>
        <td></td><td></td><td></td><td></td>
      </tr>";
    }
    ?>
  </table>

  <div class="signatures">

    <div>
      <div class="sig-label">Prepared by:</div>
      <div class="sig-name sig-normal">Sgt Joseph Christian R Ramos (Inf) PA</div>
      <div>Admin NCO</div>
    </div>

    <div>
      <div class="sig-label">Certified Correct by:</div>
      <div class="sig-name">CPT JUUNNIEL V GELBOLINGO (INF) PA</div>
      <div>Commandant</div>
    </div>

    <div>
      <div class="sig-label">Noted by:</div>
      <div class="sig-name">RONIE D CABAÑAS</div>
      <div>NSTP Director</div>
    </div>

    <div>
      <div class="sig-label">Authenticated by:</div>
      <div class="sig-name">GLIA L CHATTO</div>
      <div>Campus Registrar Designate</div>
    </div>

  </div>

</div>

<?php include 'templates_print/print_footer.php'; ?>

</body>
</html>