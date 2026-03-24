# 404 Error Handling Implementation

## Overview

This document describes the proper 404 (Page Not Found) error handling implementation for the Gestion de Stock application.

## Problem Statement

Previously, any invalid URL in the project root was redirected to `index.php` (the dashboard), which was incorrect behavior. This violated web standards and created confusion for users.

## Solution Implemented

### 1. Updated `.htaccess` Configuration

The `.htaccess` file has been modified to:

- **Allow direct access** to all physical files and directories (using `-f` and `-d` flags)
- **Define allowed routes** explicitly (only specific PHP pages and asset folders)
- **Serve 404.php** for any request that doesn't match allowed routes
- **Set correct HTTP status code** (404) via `ErrorDocument 404 /404.php`

#### Key Rules:

```apache
# Allow physical files and directories
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [L]

# Only allow specific routes to be served
RewriteCond %{REQUEST_URI} !^/(index\.php|login\.php|...other pages...)(/|$)
RewriteRule ^ - [L]

# Return 404 for anything else
ErrorDocument 404 /404.php
```

### 2. Enhanced 404.php Page

The `404.php` file now:

- **Sets correct HTTP status code** via `http_response_code(404)`
- **Displays user-friendly error message** with Tailwind CSS styling
- **Shows the requested URL** for debugging purposes
- **Provides quick navigation links** to main application pages
- **Includes return buttons** to go back or to dashboard

### 3. Error Handler Helper

A new `helpers/error_handler.php` file provides:

- `show404($message)` - Display 404 error with custom message
- `show403($message)` - Display 403 Forbidden error
- `routeExists($route)` - Check if a route is valid
- `getHttpStatusText($code)` - Get HTTP status text

#### Usage Example:

```php
<?php
require_once 'helpers/error_handler.php';

// If something doesn't exist
if (!$resource) {
    show404("La ressource demandée n'existe pas.");
}

// If access is forbidden
if (!hasPermission('admin')) {
    show403("Vous n'avez pas les permissions pour accéder à cette page.");
}
?>
```

## Routing Behavior

### Valid Routes ✓

- `/index.php` → Dashboard
- `/products.php` → Products page
- `/invoices.php` → Invoices page
- `/clients.php` → Clients page
- `/src/` → Static assets (CSS, JS)
- `/uploads/` → Uploaded files

### Invalid Routes ✗

- `/invalid-page.php` → **404 error**
- `/nonexistent.php` → **404 error**
- `/api/fake` → **404 error**
- `/admin/users` → **404 error**

## Allowed Routes List

The following routes are explicitly allowed:

**Pages:**

- index.php, login.php, 404.php, 403.php, dashboard.php
- products.php, invoices.php, clients.php, suppliers.php
- mouvments.php, inventory.php, inventory-session.php
- inventory-detail.php, invoice-detail.php, product_detail.php
- categories.php, familles.php, documentation.php
- users.php, roles.php, role_edit.php, user_roles.php
- profile.php, change_password.php

**Directories:**

- uploads/, src/, views/, public/, db/, config/
- helpers/, models/, controllers/, services/, migrations/

## Testing

Run the routing test script to verify the configuration:

```bash
php test_routing.php
```

Expected output:

```
✓ /index.php - ALLOWED
✓ /products.php - ALLOWED
✗ /invalid-page.php - BLOCKED (404)
```

## Security Considerations

1. **Config Protection**: `/config/` directory is blocked with `[F]` flag
2. **Sensitive Files**: `.env`, `.sql`, `.json` files are denied via FilesMatch
3. **Direct Access**: Only whitelisted routes can be accessed
4. **HTTP Headers**: Security headers are set (X-Frame-Options, CSP, etc.)

## Apache Requirements

This implementation requires:

- ✓ `mod_rewrite` enabled (URL rewriting)
- ✓ `.htaccess` support (AllowOverride All)
- ✓ `mod_headers` enabled (optional, for HTTP headers)
- ✓ `mod_deflate` enabled (optional, for Gzip compression)

### Verify Apache Modules

```bash
# On Windows XAMPP
# Check httpd.conf for LoadModule directives

# On Linux
apache2ctl -M | grep rewrite
apache2ctl -M | grep headers
```

## Browser HTTP Status Codes

When accessing invalid routes, the browser will now see:

```
HTTP/1.1 404 Not Found
Content-Type: text/html
```

This is correct and helps:

- Search engines understand the page doesn't exist
- Developers debug routing issues
- Browser caching to work properly

## Troubleshooting

### Issue: Still seeing dashboard for invalid URLs

**Solution:** Restart Apache to clear the `.htaccess` cache

```bash
# Windows (XAMPP)
httpd -k restart

# Linux
sudo systemctl restart apache2
```

### Issue: CSS/JS not loading on 404 page

**Solution:** Ensure `src/` folder is in the allowed routes list and check file paths are absolute.

### Issue: Physical files returning 404

**Solution:** Make sure the file exists and the path is correct. Check file permissions (644 for files, 755 for directories).

## Future Improvements

- [ ] Add request logging for 404 errors
- [ ] Create admin panel to view 404 error statistics
- [ ] Redirect old URLs to new ones (301 redirects)
- [ ] Add a search feature on 404 page
- [ ] Internationalize error messages based on user locale

## References

- Apache mod_rewrite: https://httpd.apache.org/docs/current/mod/mod_rewrite.html
- HTTP Status Codes: https://developer.mozilla.org/en-US/docs/Web/HTTP/Status
- REST API Best Practices: https://restfulapi.net/http-status-codes/
