<?php
// Ce script gère toutes les requêtes pour les pages admin
require_once 'config/config.php';
// Obtenez le chemin de l'URL demandée
$request_uri = $_SERVER['REQUEST_URI'];
$id = 0;
$index = 0;
$track = "";
$session = '';
$message = '';
$error = '';
$lastInvoiceId = 0;
$parent_invoice_number = '';
$manage_permissions = '';
$print = 0;
if (isset($_GET['index'])) {
    $index = $_GET['index'];
}
if (isset($_GET['track'])) {
    $track = $_GET['track'];
}
if (isset($_GET['id'])) {
    $id = $_GET['id'];
}
if (isset($_GET['print'])) {
    $print = $_GET['print'];
}
if (isset($_GET['last_invoice_id'])) {
    $lastInvoiceId = $_GET['last_invoice_id'];
}
if (isset($_GET['parent_invoice_number'])) {
    $parent_invoice_number = $_GET['parent_invoice_number'];
}
if (isset($_GET['session'])) {
    $session = $_GET['session'];
}
if (isset($_GET['message'])) {
    $message = $_GET['message'];
}
if (isset($_GET['error'])) {
    $error = $_GET['error'];
}
if (isset($_GET['manage_permissions'])) {
    $manage_permissions = $_GET['manage_permissions'];
}

// get all route parameters
$routeParams = $_GET;
// var_dump($routeParams);
// conbine all route parameters into a string
$routeParamsString = http_build_query($routeParams);
// var_dump($routeParamsString);
// Vous pouvez ensuite analyser l'URL demandée et inclure le contenu approprié
// par exemple :
$adminBase = BASE_ROUTE;
switch ($request_uri) {

    // inventaire
    case "$adminBase/inventory":
        include 'inventory.php';
        break;
    case "$adminBase/inventaires":
        include 'inventory.php';
        break;
    case "$adminBase/inventory-session?$routeParamsString":
        include 'inventory-session.php';
        break;
    case "$adminBase/inventaire-session?$routeParamsString":
        include 'inventory-session.php';
        break;
    case "$adminBase/inventory-detail?id=$id&session=$session":
        include 'inventory-detail.php';
        break;
    case "$adminBase/inventaire-detail?id=$id&session=$session":
        include 'inventory-detail.php';
        break;

    // mouvement
    case "$adminBase/mouvements":
        include 'mouvments.php';
        break;
    case "$adminBase/mouvements?$routeParamsString":
        include 'mouvments.php';
        break;
    case "$adminBase/mouvments":
        include 'mouvments.php';
        break;
    case "$adminBase/mouvments?$routeParamsString":
        include 'mouvments.php';
        break;

    //invoices
    case "$adminBase/invoices":
        include 'invoices.php';
        break;
    case "$adminBase/invoices?$routeParamsString":
        include 'invoices.php';
        break;
    case "$adminBase/factures":
        include 'invoices.php';
        break;
    case "$adminBase/factures?$routeParamsString":
        include 'invoices.php';
        break;
    case "$adminBase/invoice-detail?id=$id":
        include 'invoice-detail.php';
        break;
    case "$adminBase/invoice-detail?id=$id&print=$print":
        include 'invoice-detail.php';
        break;
    case "$adminBase/facture-detail?id=$id":
        include 'invoice-detail.php';
        break;
    case "$adminBase/facture-detail?id=$id&print=$print":
        include 'invoice-detail.php';
        break;
    case "$adminBase/invoice-detail?id=$id&message=$message":
        include 'invoice-detail.php';
        break;
    case "$adminBase/invoice_payment?id=$id":
        include 'invoice_payment.php';
        break;
    case "$adminBase/paiement_facture?id=$id":
        include 'invoice_payment.php';
        break;
    case "$adminBase/invoice_payment?parent_invoice_number=$parent_invoice_number&last_invoice_id=$lastInvoiceId":
        include 'invoice_payment.php';
        break;
    case "$adminBase/paiement_facture?parent_invoice_number=$parent_invoice_number&last_invoice_id=$lastInvoiceId":
        include 'invoice_payment.php';
        break;

    // produit
    case "$adminBase/product_detail?id=$id":
        include 'product_detail.php';
        break;
    case "$adminBase/produit_detail?id=$id":
        include 'product_detail.php';
        break;
    case "$adminBase/products":
        include 'products.php';
        break;
    case "$adminBase/product_import":
        include 'product_import.php';
        break;
    case "$adminBase/products?$routeParamsString":
        include 'products.php';
        break;
    case "$adminBase/produits":
        include 'products.php';
        break;
    case "$adminBase/produits?$routeParamsString":
        include 'products.php';
        break;
    // Category
    case "$adminBase/categories":
        include 'categories.php';
        break;

    // client
    case "$adminBase/clients":
        include 'clients.php';
        break;
    case "$adminBase/clients?$routeParamsString":
        include 'clients.php';
        break;
    // supliers
    case "$adminBase/suppliers":
        include 'suppliers.php';
        break;
    case "$adminBase/fournisseurs":
        include 'suppliers.php';
        break;
    // familles
    case "$adminBase/familles":
        include 'familles.php';
        break;
    // dashboard
    case "$adminBase":
        include 'index.php';
        break;
    case "$adminBase/dashboard":
        include 'index.php';
        break;
    case "$adminBase/dashboard.php":
        include 'index.php';
        break;
    case "$adminBase/admin":
        include 'index.php';
        break;
    case "$adminBase/admin.php":
        include 'index.php';
        break;
    case "$adminBase/index":
        include 'index.php';
        break;

    // Audit logs
    case "$adminBase/audit-logs":
        include 'audit-logs.php';
        break;
    case "$adminBase/audit-logs?$routeParamsString":
        include 'audit-logs.php';
        break;
    case "$adminBase/audit-log?id=$id":
        include 'audit-log-detail.php';
        break;
    case "$adminBase/failed-audit-logs":
        include 'failed-audit-logs.php';
        break;
    case "$adminBase/failed-audit-logs?$routeParamsString":
        include 'failed-audit-logs.php';
        break;
    case "$adminBase/failed-audit-log?id=$id":
        include 'failed-audit-log-detail.php';
        break;

    // user
    case "$adminBase/user_roles":
        include 'user_roles.php';
        break;
    case "$adminBase/utilisateur_roles":
        include 'user_roles.php';
        break;
    case "$adminBase/users":
        include 'users.php';
        break;
    case "$adminBase/utilisateurs":
        include 'users.php';
        break;
    case "$adminBase/roles":
        include 'roles.php';
        break;
    case "$adminBase/role_edit?id=$id&manage_permissions=$manage_permissions":
        include 'role_edit.php';
        break;
    case "$adminBase/profile":
        include 'profile.php';
        break;
    case "$adminBase/change_password":
        include 'change_password.php';
        break;
    case "$adminBase/current_user_roles_permissions":
        include 'current_user_roles_permissions.php';
        break;

    // doc
    case "$adminBase/documentation":
        include 'documentation.php';
        break;
    // Authentication
    case "$adminBase/login":
        include 'login.php';
        break;
    case "$adminBase/login?expired":
        include 'login.php';
        break;
    case "$adminBase/login?error=$error":
        include 'login.php';
        break;
    case "$adminBase/login?logged_out":
        include 'login.php';
        break;
    case "$adminBase/logout":
        include 'logout.php';
        break;

    // Autres cas...
    default:
        // Gérer les pages non trouvées ou les URL invalides
        header("HTTP/1.0 404 Not Found");
        include '404.php';
}
