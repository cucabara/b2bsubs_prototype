<?php
session_start();
$host = getenv('MYSQLHOST');
$user = getenv('MYSQLUSER');
$pass = getenv('MYSQLPASSWORD');
$db   = getenv('MYSQLDATABASE');
$port = getenv('MYSQLPORT');

$conn = new mysqli($host, $user, $pass, $db, $port);

if ($conn->connect_error) {
    // Helpful for debugging during initial setup
    die("Cloud Connection failed: " . $conn->connect_error);
}
// --- LOGIC SECTION ---
// 1. Handle Registration
if (isset($_POST['register'])) {

    $hashed_password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (business_name, email, password, customer_type, region) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("sssss", $_POST['business_name'], $_POST['email'], $hashed_password, $_POST['customer_type'], $_POST['region']);
    
    if($stmt->execute()) {
        $_SESSION['user'] = $_POST['email'];
    }
}

// 2. Handle Login
if (isset($_POST['login'])) {
    $email = $conn->real_escape_string($_POST['email']);
    $password = $_POST['password'];

    $res = $conn->query("SELECT password FROM users WHERE email='$email'");
    
    if($res->num_rows > 0) {
        $row = $res->fetch_assoc();
        // Verify the hashed password
        if (password_verify($password, $row['password'])) {
            $_SESSION['user'] = $email;
            $login_correct = true; // Correct password
        } else {
            $login_invalid = true; // Wrong password
        }
    } 
    else {
        $login_error = true; // Email not found
    }
}

// 3. Handle Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}
// 3.5 Fetch User Info if Logged In
$user = null;
if (isset($_SESSION['user'])) {
    $email = $_SESSION['user'];
    $user = $conn->query("SELECT * FROM users WHERE email='$email'")->fetch_assoc();
}

// 4. Handle Subscription Saving (The Data for n8n)
if (isset($_POST['activate_sub']) && isset($_SESSION['user'])) {
    $email = $_SESSION['user'];
    $sku = $_POST['sku'];
    $qty = (int)$_POST['quantity'];
    $freq = $_POST['frequency'];
    $bname = $user['business_name'];
    
    // Calculate initial Next Billing Date based on cycle
    $interval = ($freq == 'monthly') ? '+1 month' : '+3 months';
    $next_date = date('Y-m-d', strtotime($interval));
    
    $stmt = $conn->prepare("INSERT INTO subscriptions (user_email, sku, quantity, frequency, next_billing_date) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("ssiss", $email, $sku, $qty, $freq, $next_date);
    
    if($stmt->execute()) {

        $webhook_url = "https://n8n-jm-gglz.onrender.com/webhook/e413849f-ad63-4d98-a1b9-e3ad6486fd8c";
        $payload = json_encode([
            "email" => $email,
            "bname" => $bname,
            "freq" => $freq,
            "next_date" => $next_date,
            "sku" => $sku,
            "quantity" => $qty,
            "region" => $user['region'], // From your fetched $user object
            "customer_type" => $user['customer_type'] // From your fetched $user object
        ]);

        $ch = curl_init($webhook_url);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type:application/json'));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
       
        if ($httpCode == 200) {
            $subscription_success = $next_date;
        } else {
            $subscription_failed = true;
        }
   
    }
}

// 5. Active SKUs
$user = null;
$active_skus = [];

if (isset($_SESSION['user'])) {
    $email = $_SESSION['user'];
    // Get user details
    $user = $conn->query("SELECT * FROM users WHERE email='$email'")->fetch_assoc();
    
    // Get active SKUs 
    $active_res = $conn->query("SELECT sku FROM subscriptions WHERE user_email='$email'");
    while($row = $active_res->fetch_assoc()) {
        $active_skus[] = $row['sku'];
    }
}

// Case Study Product Samples (Prices in SGD)
$products = [
    ['name' => 'Barrier-Repair Gel', 'sku' => 'BRG-2026-MIST', 'price' => 13.13],
    ['name' => 'Peptide Eye Serum', 'sku' => 'PEP-EYE-HYBRID', 'price' => 12.51],
    ['name' => 'Medical Probiotic Lotion', 'sku' => 'MED-GLOW-PRO', 'price' => 15.63]
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Calecim Professional B2B Portal</title>
    <link rel="icon" type="image/png" href="assets/images/logo-black.png">
    <style>
        
       /* .container { max-width: 500px; margin: auto; background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); }*/
        h2 { margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 10px; }
        label { display: block; margin-top: 15px; font-weight: 600; font-size: 0.9em; }
        input, select { width: 100%; padding: 12px; margin-top: 5px; border: 1px solid #d2d5d9; border-radius: 6px; box-sizing: border-box; }
        button { width: 100%; padding: 14px; background: #008060; color: white; border: none; border-radius: 6px; font-weight: bold; margin-top: 25px; cursor: pointer; }
        .info-card { background: #f1f8f5; border-left: 4px solid #008060; padding: 15px; margin-bottom: 20px; font-size: 0.85em; }
        .toggle-link { color: #008060; text-decoration: none; display: block; text-align: center; margin-top: 15px; font-size: 0.9em; }
        select option:disabled { color: #999; background-color: #f1f1f1;font-style: italic; }
        /* Responsive Image Styling */
        img {
            display: block;
            margin: 0 auto 20px auto; /* Centers the logo and adds space below */
            max-width: 100%;          /* Ensures it never exceeds container width */
            height: auto;             /* Keeps proportions correct */
            max-height: 80px;         /* Prevents the logo from being too huge */
            object-fit: contain;      /* Ensures the image doesn't stretch */
        }

        /* Base Styles (Updated for better centering) */
        body { 
            font-family: -apple-system, sans-serif; 
            background: #f6f6f7; 
            padding: 20px; /* Reduced for mobile comfort */
            color: #202223; 
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh; /* Centers the box vertically on the screen */
            margin: 0;
        }

        .container { 
            width: 100%;
            max-width: 450px; /* Slimmer, more professional look */
            background: white; 
            padding: 30px; 
            border-radius: 12px; 
            box-shadow: 0 4px 12px rgba(0,0,0,0.08); 
            box-sizing: border-box;
        }
        
    </style>
</head>
<body>

<div class="container">
    <?php if (!$user): ?>
        <div id="login-box">
            <img src="assets/images/logo-black.png">
            <h5>Enter your B2B Partner Login Credentials</h5>
            <form method="POST">
                <label>Email Address</label>
                <input type="email" name="email" required>
                <label>Password</label>
                <input type="password" name="password" required>
                <button type="submit" name="login">Access Portal</button>
            </form>
            <a href="#" class="toggle-link" onclick="showReg()">Register New Business</a>
        </div>

        <div id="register-box" style="display:none;">
            <img src="assets/images/logo-black.png">
            <h2>Register Business</h2>
            <form method="POST">
                <input type="hidden" name="register" value="1">
                <label>Business Name</label>
                <input type="text" name="business_name" required>
                <label>Email Address</label>
                <input type="email" name="email" required>
                <label>Set Password</label>
                <input type="password" name="password" required>

                <label>Business Type</label>
                <select name="customer_type">
                    <option value="--Select--" disabled selected>— Select —</option>
                    <option value="salon">Professional Salon</option>
                    <option value="medical">Medical Clinic</option>
                </select>
                <label>Region</label>
                <select name="region">
                    <option value="--Select--" disabled selected>— Select —</option>
                    <option value="USA">USA</option>
                    <option value="Canada">Canada</option>
                    <option value="UK">UK</option>
                    <option value="EU">EU</option>
                    <option value="Australia">Australia</option>
                </select>
                <button type="submit">Create Account</button>
            </form>
            <a href="#" class="toggle-link" onclick="showLogin()">Back to Login</a>
        </div>

    <?php else: ?>
        <div class="info-card">
            <strong>Business:</strong> <?= htmlspecialchars($user['business_name']) ?><br>
            <strong>Region:</strong> <?= $user['region'] ?> | <strong>Type:</strong> <?= ucfirst($user['customer_type']) ?>
            <br><a href="?logout=1" style="color:#d82c0d; text-decoration:none;">Logout</a>
        </div>
        <img src="assets/images/logo-black.png">
        <h3>B2B Subscription Portal</h3>
        <div style="display: flex; gap: 10px; margin-bottom: 20px;">
            <button onclick="showTab('view-subs')" id="btn-view" style="margin:0; flex:1; background: #5c5f62;">My Subscriptions</button>
            <button onclick="showTab('new-sub')" id="btn-new" style="margin:0; flex:1; background: #008060;">New Subscription</button>
        </div>

        <div id="view-subs" class="tab-content">
            <h3>Active Subscriptions</h3>
            <?php
            $email = $_SESSION['user'];
            $subs = $conn->query("SELECT * FROM subscriptions WHERE user_email='$email' ORDER BY next_billing_date ASC");
            if ($subs->num_rows > 0): ?>
                <table style="width:100%; border-collapse: collapse; font-size: 0.85em;">
                    <thead>
                        <tr style="text-align:left; border-bottom: 2px solid #eee;">
                            <th style="padding:10px 0;">SKU</th>
                            <th>Qty</th>
                            <th>Next Billing</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($s = $subs->fetch_assoc()): ?>
                        <tr style="border-bottom: 1px solid #eee;">
                            <td style="padding:10px 0;"><?= $s['sku'] ?></td>
                            <td><?= $s['quantity'] ?></td>
                            <td><?= date('M d, Y', strtotime($s['next_billing_date'])) ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p style="color:#6d7175; font-size:0.9em;">No active subscriptions found.</p>
            <?php endif; ?>
        </div>

        <div id="new-sub" class="tab-content" style="display:none;">
            <h3>New Subscription</h3>
            <form id="subForm" method="POST" onsubmit="confirmSubscription(event)">
                <input type="hidden" name="activate_sub" value="1">
                
                <label>Select Product</label>
                <select name="sku" id="sku-selector" required onchange="updateLivePrice()">
                    <option value="" disabled selected>— Choose a product —</option>
                    <?php foreach($products as $p): 
                        $isAlreadySubscribed = in_array($p['sku'], $active_skus);
                    ?>
                    <option value="<?= $p['sku'] ?>" 
                            data-price="<?= $p['price'] ?>" 
                            <?= $isAlreadySubscribed ? 'disabled' : '' ?>>
                        <?= $p['name'] ?> (Sgd. <?= number_format($p['price'], 2) ?>) 
                        <?= $isAlreadySubscribed ? '— Already Active' : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>

                <label>Delivery Frequency</label>
                <select name="frequency" id="freq-selector" required onchange="updateLivePrice()">
                    <option value="--Select--" disabled selected>— Select —</option>
                    <option value="monthly">Monthly Cycle</option>
                    <option value="quarterly">Quarterly Cycle</option>
                </select>

                <label>Order Quantity</label>
                <input type="number" name="quantity" id="qty-selector" min="1" value="1" oninput="updateLivePrice()">
                
                <div id="price-preview" style="margin-top: 20px; padding: 15px; border: 2px dashed #008060; border-radius: 8px; background: #f1f8f5; display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-size: 0.9em; font-weight: bold;">Estimated Order Total:</span>
                        <span id="display-total" style="font-size: 1.4em; font-weight: 800; color: #008060;">$0.00</span>
                    </div>
                    <div id="discount-note" style="font-size: 0.75em; color: #666; margin-top: 5px;"></div>
                </div>

                <div style="font-size: 0.75em; color: #666; background: #fff8f0; padding: 10px; border-radius: 6px; margin-top: 15px;">
                    <strong>Note:</strong> Pricing is dynamic. Discounts (5%, 10%, 15%) are applied automatically based on quantity, and business type.
                </div>

                <button type="submit" id="submit-btn">Submit & Process First Order</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    function updateLivePrice() {
        const selector = document.getElementById('sku-selector');
        const selectedOption = selector.options[selector.selectedIndex];
        
        // Get base price from the data attribute
        const baseUnitPrice = selectedOption ? parseFloat(selectedOption.getAttribute('data-price')) : 0;
        
        const qtyInput = document.getElementById('qty-selector');
        const qty = parseInt(qtyInput.value) || 0;
        const freq = document.getElementById('freq-selector').value;
        
        const previewBox = document.getElementById('price-preview');
        const displayTotal = document.getElementById('display-total');
        const discountNote = document.getElementById('discount-note');
        const submitBtn = document.getElementById('submit-btn');

        // 1. Basic Validation
        if (!selector.value || freq === "--Select--" || qty < 1) {
            if(previewBox) previewBox.style.display = 'none';
            return;
        }

        // 2. Business Discount
        const customerType = "<?= isset($user['customer_type']) ? $user['customer_type'] : 'salon' ?>";
        let businessDiscount = (customerType === 'medical') ? 0.10 : 0.05;

        // 3. Volume Discount Logic
        let volumeDiscount = 0;
        if (qty >= 3 && qty <= 5) volumeDiscount = 0.05;
        else if (qty >= 6 && qty <= 8) volumeDiscount = 0.10;
        else if (qty >= 9) volumeDiscount = 0.15;

        // 4. Final Calculation
        const totalDiscount = businessDiscount + volumeDiscount;
        const finalUnitPrice = baseUnitPrice * (1 - totalDiscount);
        const totalOrder = finalUnitPrice * qty;

        // 5. Update the UI
        if (previewBox) {
            previewBox.style.display = 'block';
            displayTotal.innerText = `Sgd. ${totalOrder.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
            
            discountNote.innerHTML = `
                <b>Applied:</b> ${customerType.toUpperCase()} Discount (${(businessDiscount * 100)}%) 
                ${volumeDiscount > 0 ? ` + Volume Tier (${(volumeDiscount * 100)}%)` : ''}
                <br><span style="color:#008060">Unit Price: Sgd.${finalUnitPrice.toFixed(2)}</span>
            `;
        }
    }
    // 1. Alert for Unregistered Users (Login Error)
    <?php if (isset($login_error) && $login_error): ?>
        Swal.fire({
            icon: 'error',
            title: 'Account Not Found',
            text: 'This email is not registered in our B2B portal. Please create a business account first to access the portal.',
            confirmButtonColor: '#008060',
            footer: '<a href="#" onclick="showReg()">Register Business Account</a>'
        }).then((result) => {
            if (result.isConfirmed) {
                showReg();
            }
        });
    <?php endif; ?>

    <?php if (isset($login_invalid) && $login_invalid): ?>
        Swal.fire({
            icon: 'error',
            title: 'Email or Password incorrect',
            text: 'Please enter correct email address and password',
            confirmButtonColor: '#ef0000ff'
        }).then((result) => {
            if (result.isConfirmed) {
                showLogin();
            }
        });
    <?php endif; ?>

    <?php if (isset($login_correct) && $login_correct): ?>
        Swal.fire({
            icon: 'success',
            title: 'Login Successful!',
            text: 'You will now proceed to the main page.',
            showConfirmButton: false, // Hide button for a cleaner "auto-redirect" feel
            timer: 1000, // Pause for 1 sec
            timerProgressBar: true,
            didOpen: () => {
                Swal.showLoading(); //
            }
        }).then(() => {
            // This runs after the 1 sec are up
            window.location.href = 'index.php'; 
        });
    <?php endif; ?>

    function showTab(tabId) {
        // Hide all contents
        document.querySelectorAll('.tab-content').forEach(tab => {
            tab.style.display = 'none';
        });
        
        // Show selected content
        document.getElementById(tabId).style.display = 'block';

        // Update button colors for visual feedback
        const btnView = document.getElementById('btn-view');
        const btnNew = document.getElementById('btn-new');

        if (tabId === 'view-subs') {
            btnView.style.background = '#008060'; // Active
            btnNew.style.background = '#5c5f62';  // Inactive
        } else {
            btnView.style.background = '#5c5f62'; // Inactive
            btnNew.style.background = '#008060'; // Active
        }
    }

    function confirmSubscription(event) {
        // 1. Prevent the form from submitting immediately
        event.preventDefault();
        
        const form = event.target;
        const sku = form.querySelector('select[name="sku"]').value;
        const qty = form.querySelector('input[name="quantity"]').value;
        const freq = form.querySelector('select[name="frequency"]').value;
        
        // CAPTURE THE LIVE PRICE from the display element
        const estimatedTotal = document.getElementById('display-total').innerText;

        // 2. Calculate Dates for the Alert
        const options = { year: 'numeric', month: 'long', day: 'numeric' };
        const today = new Date();
        const activationDate = today.toLocaleDateString(undefined, options);

        // Calculate Next Billing Date
        let nextDate = new Date();
        if (freq === 'monthly') {
            nextDate.setMonth(today.getMonth() + 1);
        } else {
            nextDate.setMonth(today.getMonth() + 3);
        }
        const nextBillingDate = nextDate.toLocaleDateString(undefined, options);

        // 3. Trigger SweetAlert2 Confirmation
        Swal.fire({
            title: 'Confirm Subscription?',
            html: `
                <div style="text-align: left; background: #f9f9f9; padding: 15px; border-radius: 8px; border: 1px solid #eee; line-height: 1.6;">
                    <b>Product:</b> ${sku}<br>
                    <b>Quantity:</b> ${qty}<br>
                    <b>Cycle:</b> ${freq.charAt(0).toUpperCase() + freq.slice(1)}<br>
                    <hr style="border: 0; border-top: 1px solid #ddd; margin: 10px 0;">
                    <div style="display: flex; justify-content: space-between; font-size: 1.1em; color: #008060; font-weight: bold;">
                        <span>Initial Total:</span>
                        <span>${estimatedTotal}</span>
                    </div>
                    <hr style="border: 0; border-top: 1px solid #ddd; margin: 10px 0;">
                    <p style="margin: 0; font-size: 0.85em; color: #5c5f62;">
                        <span style="color: #008060;">●</span> <b>Activation:</b> ${activationDate}<br>
                        <span style="color: #5c5f62;">●</span> <b>Next Billing:</b> ${nextBillingDate}
                    </p>
                </div>
                <br><small><i>Note: Price includes your business and volume discounts.</i></small>`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#008060', 
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, Subscribe!',
            cancelButtonText: 'Review Details'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: 'Processing Subscription',
                    html: 'Please wait as we secure your subscription...',
                    allowOutsideClick: false,
                    showConfirmButton: false,
                    didOpen: () => {
                        Swal.showLoading();
                        form.submit();
                    }
                });
            }
        });
    }
    // 2. Alert for Successful Subscription Activation
    <?php if (isset($subscription_success)): ?>
    Swal.fire({
        icon: 'success',
        title: 'Subscription succesfully processed!',
        html: 'Your recurring order has been scheduled.<br><b>Next Billing Date:</b> <?= $subscription_success ?>',
        confirmButtonColor: '#008060',
        footer: 'Automated invoice and Shopify order generation is now active. Kindly check your registered email.'
    });
    <?php endif; ?>

    // 2. Alert for Successful Subscription Activation
    <?php if (isset($subscription_failed)): ?>
    Swal.fire({
        icon: 'error',
        title: 'Subscription Failed!',
        html: 'Your subscription has failed.',
        confirmButtonColor: '#ff0000ff',
        footer: 'Contact Administrator.'
    });
    <?php endif; ?>
    
    function showReg() { 
        document.getElementById('login-box').style.display='none'; 
        document.getElementById('register-box').style.display='block'; 
    }
    function showLogin() { 
        document.getElementById('login-box').style.display='block'; 
        document.getElementById('register-box').style.display='none'; 
    }

</script>

</body>
</html>