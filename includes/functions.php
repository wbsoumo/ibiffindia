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

    $dbYears = array_values(array_unique($dbYears));
    rsort($dbYears);

    $allYears = array_values(array_unique(array_merge($dbYears, range($baseStart, $baseEnd))));
    rsort($allYears);

    return [
        'years' => $allYears,
        'dbYears' => $dbYears,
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
?>
