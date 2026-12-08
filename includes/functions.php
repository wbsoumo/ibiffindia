<?php
/**
 * Global Helper Functions
 */

/**
 * Sanitize input data
 */
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

/**
 * Redirect to a specific URL
 */
function redirect($url) {
    if (!headers_sent()) {
        header("Location: $url");
        exit();
    } else {
        echo '<script type="text/javascript">';
        echo 'window.location.href="' . $url . '";';
        echo '</script>';
        echo '<noscript>';
        echo '<meta http-equiv="refresh" content="0;url=' . $url . '" />';
        echo '</noscript>';
        exit();
    }
}

/**
 * Generate SEO-friendly slug
 */
function createSlug($string) {
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $string)));
    return $slug;
}

/**
 * Format date for display
 */
function formatDate($date, $format = "d M, Y") {
    return date($format, strtotime($date));
}

/**
 * Check if admin is logged in
 */
function isAdminLoggedIn() {
    return isset($_SESSION['admin_id']);
}

/**
 * Set Flash Message
 */
function setFlash($key, $message) {
    $_SESSION['flash'][$key] = $message;
}

/**
 * Get Flash Message
 */
function getFlash($key) {
    if (isset($_SESSION['flash'][$key])) {
        $message = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $message;
    }
    return null;
}

/**
 * Get dynamic site setting
 */
function getSetting($key, $default = '') {
    global $db, $site_settings_cache;
    
    // Cache settings to avoid multiple DB calls
    if (!isset($site_settings_cache) && $db) {
        try {
            $stmt = $db->query("SELECT setting_key, setting_value FROM site_settings");
            if ($stmt) {
                $site_settings_cache = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            } else {
                $site_settings_cache = [];
            }
        } catch (Exception $e) {
            $site_settings_cache = [];
        }
    }
    
    return isset($site_settings_cache[$key]) ? $site_settings_cache[$key] : $default;
}

/**
 * Normalize a 2-digit or 4-digit year value (e.g. 25 -> 2025, 26 -> 2026)
 */
function normalizeYear($year) {
    $y = intval($year);
    if ($y > 0 && $y < 100) {
        $y = ($y >= 70) ? (1900 + $y) : (2000 + $y);
    }
    return $y;
}

/**
 * Check whether a normalized year falls within MySQL YEAR range (1901-2155)
 */
function isValidEditionYear($year) {
    $y = intval($year);
    return $y >= 1901 && $y <= 2155;
}

/**
 * Fetch distinct years from a content table merged with baseline edition years.
 *
 * @return array{years: int[], dbYears: int[]}
 */
function getEditionYears($db, $table, $baseStart = 2024, $baseEnd = 2017) {
    $allowedTables = ['films', 'gallery'];
    $dbYears = [];

    if ($db && in_array($table, $allowedTables, true)) {
        try {
            $stmt = $db->query("SELECT DISTINCT year FROM {$table} WHERE year IS NOT NULL AND year > 0 ORDER BY year DESC");
            if ($stmt) {
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $rawYear) {
                    $normalized = normalizeYear($rawYear);
                    if ($normalized > 0) {
                        $dbYears[] = $normalized;
                    }
                }
            }
        } catch (Exception $e) {
            $dbYears = [];
        }
    }

    $editionYears = [];
    if ($db) {
        try {
            ensureEditionsSchema($db);
            $edStmt = $db->query("SELECT year FROM editions WHERE is_active = 1 AND year > 0 ORDER BY year DESC");
            if ($edStmt) {
                foreach ($edStmt->fetchAll(PDO::FETCH_COLUMN) as $edYear) {
                    $normalized = normalizeYear($edYear);
                    if ($normalized > 0) {
                        $editionYears[] = $normalized;
                    }
                }
            }
        } catch (Exception $e) {
            $editionYears = [];
        }
    }

    $dbYears = array_values(array_unique($dbYears));
    rsort($dbYears);

    $allYears = array_values(array_unique(array_merge($dbYears, $editionYears, range($baseStart, $baseEnd))));
    rsort($allYears);

    return [
        'years' => $allYears,
        'dbYears' => $dbYears,
        'editionYears' => array_values(array_unique($editionYears)),
    ];
}

/**
 * Fetch rows for a selected edition year (matching both 4-digit and legacy 2-digit INT values).
 */
function fetchByEditionYear($db, $table, $selectedYear, $orderBy) {
    $allowedTables = ['films', 'gallery'];
    if (!$db || !in_array($table, $allowedTables, true)) {
        return [];
    }

    $selectedYear = normalizeYear($selectedYear);
    if ($selectedYear >= 2001 && $selectedYear <= 2069) {
        $stmt = $db->prepare("SELECT * FROM {$table} WHERE year IN (?, ?) ORDER BY {$orderBy}");
        $stmt->execute([$selectedYear, $selectedYear - 2000]);
    } else {
        $stmt = $db->prepare("SELECT * FROM {$table} WHERE year = ? ORDER BY {$orderBy}");
        $stmt->execute([$selectedYear]);
    }

    return $stmt->fetchAll();
}

/**
 * Safely check if a column exists on a table and add it if missing.
 */
function ensureTableColumn($db, $table, $column, $definition) {
    static $checked = [];
    $key = $table . '.' . $column;
    if (isset($checked[$key]) || !$db) {
        return;
    }
    $checked[$key] = true;
    try {
        $stmt = $db->query("SHOW COLUMNS FROM `{$table}` LIKE " . $db->quote($column));
        if ($stmt && !$stmt->fetch()) {
            $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    } catch (Exception $e) {
        // Ignore if table doesn't exist or DB isn't MySQL
    }
}

/**
 * Ensure gallery table has modern category column.
 */
function ensureGallerySchema($db) {
    ensureTableColumn($db, 'gallery', 'category', "VARCHAR(100) DEFAULT 'General'");
}

/**
 * Ensure films table has awards, festival_status, language, country, banner, is_featured, and extended columns.
 */
function ensureFilmsSchema($db) {
    $columns = [
        'banner' => 'VARCHAR(255) DEFAULT NULL',
        'language' => 'VARCHAR(100) DEFAULT NULL',
        'country' => 'VARCHAR(100) DEFAULT NULL',
        'awards' => 'TEXT',
        'festival_status' => "VARCHAR(255) DEFAULT 'Official Selection'",
        'is_featured' => 'TINYINT(1) DEFAULT 0',
        'directors_statement' => 'TEXT',
        'cinematographer' => 'VARCHAR(255)',
        'composer' => 'VARCHAR(255)',
        'editor' => 'VARCHAR(255)',
        'production_company' => 'VARCHAR(255)',
        'press_quotes' => 'TEXT',
        'budget' => 'VARCHAR(100)',
        'filming_locations' => 'VARCHAR(255)',
        'aspect_ratio' => 'VARCHAR(50)',
        'sound_mix' => 'VARCHAR(100)',
    ];
    foreach ($columns as $col => $def) {
        ensureTableColumn($db, 'films', $col, $def);
    }
}

/**
 * Ensure editions table exists for centralized festival edition metadata.
 */
function ensureEditionsSchema($db) {
    if (!$db) {
        return;
    }
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS editions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            year INT UNIQUE NOT NULL,
            title VARCHAR(255) NOT NULL,
            subtitle VARCHAR(255) DEFAULT NULL,
            dates_text VARCHAR(255) DEFAULT NULL,
            venue_text VARCHAR(255) DEFAULT NULL,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
    } catch (Exception $e) {
        // Ignore
    }
}

/**
 * Send JSON response for AJAX upload forms or fallback to flash + redirect for standard POSTs.
 */
function respondFormSuccess($isAjax, $redirectUrl, $message) {
    setFlash('success', $message);
    if ($isAjax) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'redirect' => $redirectUrl, 'message' => $message]);
        exit();
    }
    redirect($redirectUrl);
}

function respondFormError($isAjax, $errorMessage) {
    if ($isAjax) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $errorMessage]);
        exit();
    }
}
?>
