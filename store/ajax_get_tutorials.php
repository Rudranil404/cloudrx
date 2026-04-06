<?php
// /cloudrx/store_admin/ajax_get_tutorials.php
header('Content-Type: application/json');

// This is a static list. In a real application, this data would come from a database.
$tutorials = [
    [
        'category' => 'Getting Started',
        'title' => 'Understanding the Dashboard',
        'description' => 'A quick tour of the main dashboard, its charts, and quick-action buttons.',
        'icon' => 'fa-tachometer-alt',
        'keywords' => 'dashboard, home, stats, charts, overview, welcome',
        'content' => 'The dashboard is your command center. Here\'s what you see:<ul><li><strong>Quick Action Buttons:</strong> Instantly create a New Sales Invoice, Purchase Order (PO), or Purchase Entry.</li><li><strong>Statistical Cards:</strong> At a glance, see your total stock value, purchase order statuses, and stock value by expiry.</li><li><strong>Trend Charts:</strong> Visualize your sales and purchase trends over the last 7 days.</li><li><strong>Alerts:</strong> View lists of recently expired items and get notified about your subscription status.</li></ul>'
    ],
    [
        'category' => 'Getting Started',
        'title' => 'Initial Stock Upload',
        'description' => 'How to perform the one-time entry of all your existing physical stock into the system.',
        'icon' => 'fa-boxes-stacked',
        'keywords' => 'initial, remaining, stock, upload, setup, first time, inventory',
        'content' => 'This is a critical one-time setup process.<ul><li>Navigate to <strong>Purchase > Remaining Stock Entry</strong>. (This menu is only available during the setup phase).</li><li>Use the form to add each item from your physical inventory. You must provide the <strong>Batch Number, Expiry Date, Quantity, and Cost Price</strong> for each entry.</li><li>Click "Save Entry" to add the items to the list without leaving the page.</li><li>Once you have entered ALL your existing stock, click the <strong>"Done Uploading All Stock"</strong> button. After confirming, this feature will be locked.</li></ul>'
    ],
    [
        'category' => 'Inventory',
        'title' => 'How to Add a New Item',
        'description' => 'Learn the step-by-step process of adding a new product to your master inventory list.',
        'icon' => 'fa-pills',
        'keywords' => 'item, product, new, add, inventory, master',
        'content' => 'To add a new item, navigate to <strong>Masters > Item Master</strong>.<ul><li>Fill in the required fields like <strong>Item Name</strong> and <strong>Price (MRP)</strong>.</li><li>You can add many optional details like Generic Name, HSN Code, Company, and assign it to a Category, Type, and Pack.</li><li>Under <strong>Sales Restrictions</strong>, you can set rules like disallowing discounts or flagging it as a Schedule Product.</li><li>Click the "Add" button to save the new item to your master list.</li></ul>'
    ],
    [
        'category' => 'Inventory',
        'title' => 'Creating a Purchase Order (PO)',
        'description' => 'A guide on how to create and manage purchase orders to send to your dealers and suppliers.',
        'icon' => 'fa-file-invoice',
        'keywords' => 'purchase, order, po, dealer, supplier, buy',
        'content' => 'Go to <strong>Purchase > New Purchase Order</strong>.<ul><li>First, select a <strong>Dealer</strong> from the dropdown. You will be asked if you want to auto-load items mapped to that dealer.</li><li>The system automatically generates a unique <strong>PO Invoice No</strong>.</li><li>Add items to the PO by searching for them in the table.</li><li>Enter the <strong>Quantity</strong> and <strong>Cost Price</strong> for each item. Discount and GST percentages can also be added.</li><li>Click "Save Purchase Order" to finalize it. The PO will now appear in the Purchase Order List with a "Pending" status.</li></ul>'
    ],
    [
        'category' => 'Inventory',
        'title' => 'Receiving Goods (Purchase Entry)',
        'description' => 'Follow these steps to receive items against a purchase order and update your stock levels.',
        'icon' => 'fa-truck-loading',
        'keywords' => 'receive, goods, stock, purchase, entry, inventory, po',
        'content' => 'You can create a Purchase Entry in two ways:<ul><li><strong>From a PO:</strong> Go to the <strong>Purchase > Purchase Order List</strong>, find a "Pending" PO, and click the blue truck icon (<i class="fas fa-truck"></i>). This pre-fills the entry with items from the PO.</li><li><strong>Manually:</strong> Go to <strong>Purchase > New Purchase Entry</strong>.</li></ul>In the form, you must enter the correct <strong>Batch Number</strong> and <strong>Expiry Date</strong> for each item. Once you save, your inventory stock levels will be updated automatically.'
    ],
    [
        'category' => 'Sales',
        'title' => 'Creating a Sales Invoice',
        'description' => 'Learn how to bill customers, manage discounts and taxes, and process payments.',
        'icon' => 'fa-cash-register',
        'keywords' => 'sales, invoice, bill, new, customer, payment',
        'content' => 'Navigate to <strong>Sales > New Sales Invoice</strong>.<ul><li>Enter the Patient and referring Doctor details at the top.</li><li>In the table, start typing an item name in the "Product Name" field. An autocomplete list will appear showing available batches and quantities.</li><li>Select an item. The Batch, Expiry, and MRP will be filled automatically.</li><li>Adjust the <strong>Quantity</strong>. You can also add a <strong>Discount %</strong> or modify the <strong>GST %</strong> if needed.</li><li>The totals at the bottom will update in real-time.</li><li>Enter the <strong>Amount Paid</strong> by the customer to calculate the Balance Due.</li><li>Click "Save & Print" to complete the sale.</li></ul>'
    ],
    [
        'category' => 'Reports',
        'title' => 'Using the Notebook',
        'description' => 'How to use the Notebook to quickly manage out-of-stock and expired items.',
        'icon' => 'fa-book',
        'keywords' => 'notebook, stock, expiry, alerts, out of stock, expired',
        'content' => 'The Notebook is your daily action list for inventory. Go to <strong>Reports > Stock Alerts Notebook</strong>.<ul><li><strong>Out of Stock Items:</strong> This list shows all items with zero quantity. You can select one or more items using the checkboxes and click "Add to Purchase Order" to quickly generate a new PO for them.</li><li><strong>Expired Items:</strong> This list shows all item batches that have already expired. You can select them and click "Delete Selected" to remove them from your inventory permanently.</li></ul>'
    ],
    [
        'category' => 'Admin',
        'title' => 'Managing Users & Roles',
        'description' => 'Understand how to create user accounts and assign specific permissions using roles.',
        'icon' => 'fa-users-cog',
        'keywords' => 'user, role, permission, access, control, security, admin',
        'content' => 'User control is managed in two steps:<ul><li><strong>1. Create a Role:</strong> Go to <strong>User Control > Role Management</strong>. Create a role like "Pharmacist" or "Cashier". Use the checklist to assign the specific permissions this role should have (e.g., only access to the Sales module).</li><li><strong>2. Create a User:</strong> Go to <strong>User Control > User Management</strong>. Create a new user account and assign the role you just created from the "Role" dropdown. The user will only be able to access the features you permitted for that role.</li></ul>'
    ],
    [
        'category' => 'Admin',
        'title' => 'Configuring Store Settings',
        'description' => 'How to update your store details, upload documents, and set terms and conditions.',
        'icon' => 'fa-cog',
        'keywords' => 'settings, configuration, terms, documents, logo, invoice prefix',
        'content' => 'Navigate to your <strong>Profile Dropdown > Settings</strong>.<ul><li><strong>Store Details:</strong> Update your store\'s contact information. Note: Some fields like Store Name and Invoice Prefix can only be set once.</li><li><strong>Document Uploads:</strong> Upload your store logo and other official license documents.</li><li><strong>Item Warnings:</strong> Set a time period (e.g., 90 days) to get an alert on the dashboard for items expiring soon.</li><li><strong>Terms & Conditions:</strong> Write the default terms that will be printed at the bottom of your Sales Invoices and Purchase Orders.</li></ul>'
    ]
];

$term = isset($_GET['term']) ? strtolower(trim($_GET['term'])) : '';
$category = isset($_GET['category']) ? $_GET['category'] : '';

$filtered_tutorials = array_filter($tutorials, function($tutorial) use ($term, $category) {
    $term_match = true;
    $category_match = true;

    if (!empty($term)) {
        $term_match = (
            stripos($tutorial['title'], $term) !== false ||
            stripos($tutorial['description'], $term) !== false ||
            stripos($tutorial['keywords'], $term) !== false
        );
    }

    if (!empty($category)) {
        $category_match = ($tutorial['category'] === $category);
    }

    return $term_match && $category_match;
});

// Re-index the array to ensure it's a JSON array, not an object
echo json_encode(array_values($filtered_tutorials));