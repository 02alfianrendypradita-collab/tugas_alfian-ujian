
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

// Barcode hanya boleh diakses admin dan petugas
if (!in_array($_SESSION['role'] ?? '', ['admin', 'petugas'], true)) {
    header("Location: ../auth/login.php");
    exit;
}

$q = trim($_GET['q'] ?? '');

if ($q !== '') {
    $keyword = "%{$q}%";

    $stmt = mysqli_prepare($conn, "
        SELECT b.*, k.nama_kategori
        FROM barang b
        LEFT JOIN kategori k ON b.kategori_id = k.id
        WHERE b.kode_barang LIKE ?
           OR b.nama_barang LIKE ?
           OR b.kode_aset LIKE ?
        ORDER BY b.nama_barang ASC
    ");

    mysqli_stmt_bind_param($stmt, "sss", $keyword, $keyword, $keyword);
    mysqli_stmt_execute($stmt);
    $barang = mysqli_stmt_get_result($stmt);

} else {

    $barang = mysqli_query($conn, "
        SELECT b.*, k.nama_kategori
        FROM barang b
        LEFT JOIN kategori k ON b.kategori_id = k.id
        ORDER BY b.nama_barang ASC
    ");
}

if (!$barang) {
    die("Gagal mengambil data barang: " . htmlspecialchars(mysqli_error($conn)));
}

$totalBarang = mysqli_num_rows($barang);
$nomor = 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Barcode Barang - LabLoan</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script src="https://unpkg.com/html5-qrcode"></script>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Poppins, sans-serif;
}

body {
    background: #f3f6fb;
    color: #26374b;
    padding: 30px;
}

.container {
    max-width: 1200px;
    margin: auto;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.header h2 {
    font-size: 24px;
}

.header p {
    color: #8995a5;
    font-size: 13px;
    margin-top: 5px;
}

.actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.btn {
    display: inline-block;
    padding: 11px 17px;
    border: none;
    border-radius: 8px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: .2s;
}

.btn:hover {
    opacity: .85;
    transform: translateY(-1px);
}

.btn-blue {
    background: #17649a;
    color: white;
}

.btn-green {
    background: #16845a;
    color: white;
}

.btn-gray {
    background: #e8edf3;
    color: #34465c;
}

.info {
    background: white;
    padding: 20px;
    border-radius: 12px;
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.info strong {
    font-size: 24px;
    color: #17649a;
}

.search {
    background: white;
    padding: 18px;
    border-radius: 12px;
    margin-bottom: 22px;
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.search input {
    flex: 1;
    min-width: 180px;
    padding: 12px;
    border: 1px solid #dce3ec;
    border-radius: 8px;
    outline: none;
    font-size: 13px;
}

.search input:focus {
    border-color: #17649a;
}

.search button {
    border: none;
    padding: 10px 18px;
    background: #17649a;
    color: white;
    border-radius: 8px;
    cursor: pointer;
}

.scanner-card {
    display: none;
    background: white;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 22px;
    box-shadow: 0 4px 12px rgba(0,0,0,.03);
}

.scanner-card h3 {
    margin-bottom: 8px;
    font-size: 17px;
}

.scanner-card p {
    font-size: 12px;
    color: #8995a5;
    margin-bottom: 15px;
}

#reader {
    max-width: 500px;
    margin: auto;
}

.scanner-buttons {
    display: flex;
    justify-content: center;
    gap: 10px;
    margin-top: 15px;
}

.scan-result {
    display: none;
    padding: 13px;
    margin-top: 15px;
    border-radius: 8px;
    background: #e4f7ec;
    color: #16845a;
    font-size: 13px;
    overflow-wrap: anywhere;
}

.grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
}

.barcode-item {
    background: white;
    border: 1px solid #e5eaf0;
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 4px 12px rgba(0,0,0,.03);
    break-inside: avoid;
}

.barcode-item h3 {
    font-size: 14px;
    margin-bottom: 5px;
}

.barcode-item .kategori {
    font-size: 11px;
    color: #8995a5;
}

.barcode {
    width: 100%;
    max-width: 280px;
    height: 90px;
    margin: 15px auto 5px;
}

.kode {
    font-size: 13px;
    font-weight: 700;
    letter-spacing: 1px;
    margin-bottom: 12px;
    overflow-wrap: anywhere;
}

.detail {
    font-size: 11px;
    color: #69788b;
    margin-bottom: 15px;
}

.empty {
    background: white;
    padding: 40px;
    text-align: center;
    border-radius: 12px;
    grid-column: 1 / -1;
    color: #7c8999;
}

@media(max-width:900px) {
    .grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width:600px) {
    body {
        padding: 15px;
    }

    .grid {
        grid-template-columns: 1fr;
    }

    .header h2 {
        font-size: 20px;
    }

    .search input {
        min-width: 100%;
    }
}

@media print {
    @page {
        size: A4;
        margin: 10mm;
    }

    body {
        background: white;
        padding: 0;
        color: black;
    }

    .no-print {
        display: none !important;
    }

    .container {
        max-width: none;
    }

    .grid {
        grid-template-columns: repeat(2, 1fr);
        gap: 10px;
    }

    .barcode-item {
        border: 1px solid #777;
        border-radius: 0;
        box-shadow: none;
        padding: 12px;
    }

    body.print-one .barcode-item:not(.selected) {
        display: none !important;
    }

    .barcode {
        max-width: 100%;
        height: 75px;
    }

    .barcode-item h3 {
        font-size: 12px;
    }
}
</style>
</head>

<body>

<div class="container">

    <!-- HEADER -->
    <div class="header no-print">

        <div>
            <h2>🏷️ Barcode Barang</h2>
            <p>Kelola, scan, cari, dan cetak barcode inventaris laboratorium.</p>
        </div>

        <div class="actions">

            <a href="dashboard.php" class="btn btn-gray">
                ← Dashboard
            </a>

            <button class="btn btn-blue" type="button" onclick="bukaScanner()">
                📷 Scan Barcode
            </button>

            <button class="btn btn-green" type="button" onclick="cetakSemua()">
                🖨 Cetak Semua
            </button>

        </div>

    </div>

    <!-- STATISTIK -->
    <div class="info">
        <div>
            <div>Total Barang Ditemukan</div>
            <small>Jumlah data berdasarkan pencarian</small>
        </div>

        <strong><?= $totalBarang ?></strong>
    </div>

    <!-- FORM PENCARIAN -->
    <form method="GET" class="search no-print" id="formCari">

        <input
            type="text"
            name="q"
            id="inputCari"
            placeholder="Masukkan nama, kode barang, atau kode aset..."
            value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>"
        >

        <button type="submit">
            🔍 Cari Barang
        </button>

        <a href="barcode_barang.php" class="btn btn-gray">
            Reset
        </a>

    </form>

    <!-- SCANNER -->
    <div class="scanner-card no-print" id="scannerCard">

        <h3>📷 Scan Barcode Barang</h3>

        <p>
            Arahkan kamera ke barcode batang atau QR Code barang.
            Sistem akan otomatis mencari barang berdasarkan hasil scan.
        </p>

        <div id="reader"></div>

        <div class="scanner-buttons">

            <button
                class="btn btn-gray"
                type="button"
                onclick="tutupScanner()"
            >
                ✖ Tutup Kamera
            </button>

        </div>

        <div class="scan-result" id="scanResult"></div>

    </div>

    <!-- DAFTAR BARANG -->
    <div class="grid">

        <?php if ($totalBarang > 0): ?>

            <?php while ($row = mysqli_fetch_assoc($barang)): ?>

                <?php
                    $nomor++;
                    $kode = $row['kode_barang'];
                ?>

                <div class="barcode-item" data-id="<?= $nomor ?>">

                    <h3>
                        <?= htmlspecialchars($row['nama_barang']) ?>
                    </h3>

                    <div class="kategori">
                        <?= htmlspecialchars($row['nama_kategori'] ?? 'Tanpa kategori') ?>
                    </div>

                    <svg
                        class="barcode"
                        data-code="<?= htmlspecialchars($kode, ENT_QUOTES, 'UTF-8') ?>"
                    ></svg>

                    <div class="kode">
                        <?= htmlspecialchars($kode) ?>
                    </div>

                    <div class="detail">

                        Kode Aset:
                        <?= htmlspecialchars($row['kode_aset'] ?? '-') ?>

                        <br>

                        Stok: <?= (int)$row['stok'] ?> |

                        Kondisi:
                        <?= htmlspecialchars($row['kondisi']) ?>

                    </div>

                    <button
                        type="button"
                        class="btn btn-blue no-print"
                        onclick="cetakSatu(<?= $nomor ?>)"
                    >
                        🖨 Cetak Barcode
                    </button>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="empty">

                <h3>🔍 Barang tidak ditemukan</h3>

                <p>
                    Silakan periksa kode barcode atau nama barang.
                </p>

            </div>

        <?php endif; ?>

    </div>

</div>

<script>
let scanner = null;
let scannerAktif = false;
let sedangMemproses = false;

// ======================================
// GENERATE BARCODE
// ======================================
document.addEventListener("DOMContentLoaded", function () {

    document.querySelectorAll(".barcode").forEach(function (element) {

        const kode = element.dataset.code;

        try {

            JsBarcode(element, kode, {
                format: "CODE128",
                width: 2,
                height: 65,
                displayValue: false,
                margin: 5,
                lineColor: "#000000"
            });

        } catch (error) {

            element.outerHTML =
                '<p style="color:red">Kode barcode tidak valid</p>';

        }

    });

});

// ======================================
// BUKA SCANNER
// ======================================
async function bukaScanner() {

    if (scannerAktif) return;

    if (typeof Html5Qrcode === "undefined") {

        alert("Library scanner gagal dimuat. Periksa koneksi internet.");
        return;

    }

    document.getElementById("scannerCard").style.display = "block";

    document.getElementById("scanResult").style.display = "none";

    scanner = new Html5Qrcode("reader", {
        formatsToSupport: [
            Html5QrcodeSupportedFormats.CODE_128,
            Html5QrcodeSupportedFormats.CODE_39,
            Html5QrcodeSupportedFormats.EAN_13,
            Html5QrcodeSupportedFormats.EAN_8,
            Html5QrcodeSupportedFormats.UPC_A,
            Html5QrcodeSupportedFormats.UPC_E,
            Html5QrcodeSupportedFormats.ITF,
            Html5QrcodeSupportedFormats.QR_CODE
        ],
        verbose: false
    });

    try {

        await scanner.start(
            { facingMode: "environment" },

            {
                fps: 10,
                qrbox: {
                    width: 280,
                    height: 150
                },
                aspectRatio: 1.5
            },

            async function (decodedText) {

                if (sedangMemproses) return;

                sedangMemproses = true;

                const kode = decodedText.trim();

                document.getElementById("inputCari").value = kode;

                const hasil = document.getElementById("scanResult");

                hasil.style.display = "block";
                hasil.innerHTML =
                    "✅ Barcode terbaca: <strong>" +
                    escapeHTML(kode) +
                    "</strong><br>Mencari barang...";

                await tutupScanner();

                // Cari berdasarkan kode yang telah dipindai.
                // Parameter dikirim ke PHP menggunakan GET.
                document.getElementById("formCari").requestSubmit();

            },

            function (errorMessage) {
                // Tidak perlu menampilkan error setiap frame.
            }

        );

        scannerAktif = true;

    } catch (error) {

        console.error(error);

        alert(
            "Kamera tidak dapat dibuka. Izinkan akses kamera pada browser dan pastikan menggunakan localhost atau HTTPS."
        );

        document.getElementById("scannerCard").style.display = "none";

        scanner = null;
        scannerAktif = false;

    }

}

// ======================================
// TUTUP SCANNER
// ======================================
async function tutupScanner() {

    if (scanner && scannerAktif) {

        try {

            await scanner.stop();
            await scanner.clear();

        } catch (error) {

            console.error("Gagal menutup kamera:", error);

        }

    }

    scanner = null;
    scannerAktif = false;
    document.getElementById("scannerCard").style.display = "none";

}

// ======================================
// ESCAPE HTML
// ======================================
function escapeHTML(text) {

    const div = document.createElement("div");
    div.textContent = text;

    return div.innerHTML;

}

// ======================================
// CETAK SEMUA
// ======================================
function cetakSemua() {

    document.body.classList.remove("print-one");

    window.print();

}

// ======================================
// CETAK SATU BARCODE
// ======================================
function cetakSatu(id) {

    document.querySelectorAll(".barcode-item").forEach(function(item) {

        item.classList.remove("selected");

    });

    const item = document.querySelector(
        '.barcode-item[data-id="' + id + '"]'
    );

    if (!item) return;

    item.classList.add("selected");

    document.body.classList.add("print-one");

    window.print();

}

// ======================================
// SETELAH PRINT
// ======================================
window.addEventListener("afterprint", function() {

    document.body.classList.remove("print-one");

    document.querySelectorAll(".barcode-item").forEach(function(item) {

        item.classList.remove("selected");

    });

});
</script>

</body>
</html>
