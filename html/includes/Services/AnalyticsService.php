<?php

namespace MediaBrain\Services;

class AnalyticsService {
    private static $instance = null;
    private AnalyticsStorage $storage;
    
    private function __construct() {
        if (!defined('STORAGE_PATH')) {
            throw new \RuntimeException('Analytics requires the configured storage root.');
        }
        $this->storage = new AnalyticsStorage(STORAGE_PATH);
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new AnalyticsService();
        }
        return self::$instance;
    }
    
    public function trackPageView($data = []) {
        try {
            $visit = [
                'timestamp' => time(),
                'datetime' => date('Y-m-d H:i:s'),
                'page' => $_GET['app'] ?? 'home',
                'subpage' => $_GET['p'] ?? null,
                'url' => $_SERVER['REQUEST_URI'] ?? '',
                'referrer' => $_SERVER['HTTP_REFERER'] ?? null,
                'ip' => $this->getClientIP(),
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
                'browser' => $this->getBrowser(),
                'os' => $this->getOS(),
                'device_type' => $this->getDeviceType(),
                'session_id' => session_id(),
                'user' => isset($_SESSION['user']) ? (is_array($_SESSION['user']) ? $_SESSION['user']['username'] : $_SESSION['user']) : 'anonymous',
                'is_authenticated' => isset($_SESSION['user']),
            ];
            
            // Merge with any additional data
            $visit = array_merge($visit, $data);
            
            // Store visit
            $this->storeVisit($visit);
            
            // Update daily stats
            $this->updateDailyStats($visit);
            
        } catch (\Exception $e) {
            error_log("Analytics tracking error: " . $e->getMessage());
        }
    }
    
    private function storeVisit($visit) {
        $this->storage->update('visits', static function (array $visits) use ($visit): array {
            $visits[] = $visit;
            return array_slice($visits, -10000);
        });
    }
    
    private function updateDailyStats($visit) {
        $this->storage->update('daily', static function (array $stats) use ($visit): array {
            $date = date('Y-m-d', $visit['timestamp']);

            if (!isset($stats[$date])) {
                $stats[$date] = [
                    'date' => $date,
                    'total_visits' => 0,
                    'unique_visitors' => [],
                    'pages' => [],
                    'browsers' => [],
                    'devices' => [],
                    'authenticated_visits' => 0,
                    'anonymous_visits' => 0,
                ];
            }

            $stats[$date]['total_visits']++;
            if (!in_array($visit['ip'], $stats[$date]['unique_visitors'])) {
                $stats[$date]['unique_visitors'][] = $visit['ip'];
            }
            foreach (['page' => 'pages', 'browser' => 'browsers', 'device_type' => 'devices'] as $key => $group) {
                $value = $visit[$key];
                $stats[$date][$group][$value] = ($stats[$date][$group][$value] ?? 0) + 1;
            }
            if ($visit['is_authenticated']) {
                $stats[$date]['authenticated_visits']++;
            } else {
                $stats[$date]['anonymous_visits']++;
            }
            if (count($stats) > 90) {
                ksort($stats);
                $stats = array_slice($stats, -90, null, true);
            }
            return $stats;
        });
    }
    
    private function loadVisits() {
        return $this->storage->read('visits');
    }
    
    private function loadDailyStats() {
        return $this->storage->read('daily');
    }
    
    public function getOverviewStats($days = 30) {
        $stats = $this->loadDailyStats();
        $startDate = date('Y-m-d', strtotime("-{$days} days"));
        
        $totalVisits = 0;
        $uniqueVisitors = [];
        $pageViews = [];
        $browsers = [];
        $devices = [];
        $authVisits = 0;
        $anonVisits = 0;
        
        foreach ($stats as $date => $dayStat) {
            if ($date >= $startDate) {
                $totalVisits += $dayStat['total_visits'];
                $uniqueVisitors = array_merge($uniqueVisitors, $dayStat['unique_visitors']);
                $authVisits += $dayStat['authenticated_visits'];
                $anonVisits += $dayStat['anonymous_visits'];
                
                foreach ($dayStat['pages'] as $page => $count) {
                    if (!isset($pageViews[$page])) {
                        $pageViews[$page] = 0;
                    }
                    $pageViews[$page] += $count;
                }
                
                foreach ($dayStat['browsers'] as $browser => $count) {
                    if (!isset($browsers[$browser])) {
                        $browsers[$browser] = 0;
                    }
                    $browsers[$browser] += $count;
                }
                
                foreach ($dayStat['devices'] as $device => $count) {
                    if (!isset($devices[$device])) {
                        $devices[$device] = 0;
                    }
                    $devices[$device] += $count;
                }
            }
        }
        
        arsort($pageViews);
        arsort($browsers);
        arsort($devices);
        
        return [
            'total_visits' => $totalVisits,
            'unique_visitors' => count(array_unique($uniqueVisitors)),
            'authenticated_visits' => $authVisits,
            'anonymous_visits' => $anonVisits,
            'pages' => $pageViews,
            'browsers' => $browsers,
            'devices' => $devices,
            'period_days' => $days,
        ];
    }
    
    public function getChartData($days = 30) {
        $stats = $this->loadDailyStats();
        $startDate = date('Y-m-d', strtotime("-{$days} days"));
        
        $labels = [];
        $visits = [];
        $uniqueVisitors = [];
        
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $labels[] = date('M j', strtotime($date));
            
            if (isset($stats[$date])) {
                $visits[] = $stats[$date]['total_visits'];
                $uniqueVisitors[] = count($stats[$date]['unique_visitors']);
            } else {
                $visits[] = 0;
                $uniqueVisitors[] = 0;
            }
        }
        
        return [
            'labels' => $labels,
            'visits' => $visits,
            'unique_visitors' => $uniqueVisitors,
        ];
    }
    
    public function getRecentVisits($limit = 50) {
        $visits = $this->loadVisits();
        return array_slice(array_reverse($visits), 0, $limit);
    }
    
    public function getTopPages($limit = 10, $days = 30) {
        $stats = $this->getOverviewStats($days);
        $pages = $stats['pages'];
        return array_slice($pages, 0, $limit, true);
    }
    
    private function getClientIP() {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        
        // Check for proxy headers
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
        }
        
        // Anonymize IP for privacy (remove last octet)
        $parts = explode('.', $ip);
        if (count($parts) === 4) {
            $parts[3] = 'xxx';
            $ip = implode('.', $parts);
        }
        
        return $ip;
    }
    
    private function getBrowser() {
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        if (strpos($userAgent, 'Firefox') !== false) return 'Firefox';
        if (strpos($userAgent, 'Chrome') !== false) return 'Chrome';
        if (strpos($userAgent, 'Safari') !== false) return 'Safari';
        if (strpos($userAgent, 'Edge') !== false) return 'Edge';
        if (strpos($userAgent, 'Opera') !== false) return 'Opera';
        if (strpos($userAgent, 'MSIE') !== false || strpos($userAgent, 'Trident') !== false) return 'IE';
        
        return 'Other';
    }
    
    private function getOS() {
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        if (strpos($userAgent, 'Windows') !== false) return 'Windows';
        if (strpos($userAgent, 'Mac') !== false) return 'macOS';
        if (strpos($userAgent, 'Linux') !== false) return 'Linux';
        if (strpos($userAgent, 'Android') !== false) return 'Android';
        if (strpos($userAgent, 'iOS') !== false || strpos($userAgent, 'iPhone') !== false || strpos($userAgent, 'iPad') !== false) return 'iOS';
        
        return 'Other';
    }
    
    private function getDeviceType() {
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        if (preg_match('/mobile|android|iphone|ipad|phone/i', $userAgent)) {
            return 'Mobile';
        }
        if (preg_match('/tablet|ipad/i', $userAgent)) {
            return 'Tablet';
        }
        
        return 'Desktop';
    }
    
    public function getActiveUsers($timeWindowMinutes = 5) {
        $visits = $this->loadVisits();
        $cutoffTime = time() - ($timeWindowMinutes * 60);
        
        $activeSessions = [];
        foreach ($visits as $visit) {
            if ($visit['timestamp'] >= $cutoffTime) {
                $activeSessions[$visit['session_id']] = [
                    'user' => $visit['user'],
                    'last_seen' => $visit['timestamp'],
                    'page' => $visit['page']
                ];
            }
        }
        
        return [
            'count' => count($activeSessions),
            'sessions' => array_values($activeSessions),
            'time_window_minutes' => $timeWindowMinutes
        ];
    }
    
    public function trackSearchQuery($query, $resultCount = 0, $app = 'bibleBot') {
        try {
            $searchData = [
                'timestamp' => time(),
                'datetime' => date('Y-m-d H:i:s'),
                'query' => $query,
                'app' => $app,
                'result_count' => $resultCount,
                'user' => isset($_SESSION['user']) ? (is_array($_SESSION['user']) ? $_SESSION['user']['username'] : $_SESSION['user']) : 'anonymous',
                'session_id' => session_id(),
            ];
            
            $this->storage->update('searches', static function (array $searches) use ($searchData): array {
                $searches[] = $searchData;
                return array_slice($searches, -5000);
            });
        } catch (\Exception $e) {
            error_log("Search tracking error: " . $e->getMessage());
        }
    }
    
    public function getTopSearches($limit = 20, $days = 30) {
        $searches = $this->storage->read('searches');
        $cutoffTime = time() - ($days * 24 * 60 * 60);
        
        $queryCounts = [];
        foreach ($searches as $search) {
            if ($search['timestamp'] >= $cutoffTime) {
                $query = strtolower(trim($search['query']));
                if (!isset($queryCounts[$query])) {
                    $queryCounts[$query] = [
                        'query' => $search['query'], // Keep original case
                        'count' => 0,
                        'total_results' => 0
                    ];
                }
                $queryCounts[$query]['count']++;
                $queryCounts[$query]['total_results'] += $search['result_count'];
            }
        }
        
        // Sort by count descending
        usort($queryCounts, function($a, $b) {
            return $b['count'] - $a['count'];
        });
        
        return array_slice($queryCounts, 0, $limit);
    }
    
    public function trackError($errorData) {
        try {
            $errorRecord = [
                'timestamp' => time(),
                'datetime' => date('Y-m-d H:i:s'),
                'message' => $errorData['message'] ?? '',
                'file' => $errorData['file'] ?? '',
                'line' => $errorData['line'] ?? 0,
                'type' => $errorData['type'] ?? 'error',
                'user' => isset($_SESSION['user']) ? (is_array($_SESSION['user']) ? $_SESSION['user']['username'] : $_SESSION['user']) : 'anonymous',
                'url' => $_SERVER['REQUEST_URI'] ?? '',
            ];
            
            $this->storage->update('errors', static function (array $errors) use ($errorRecord): array {
                $errors[] = $errorRecord;
                return array_slice($errors, -1000);
            });
            
            // Also update daily stats
            $this->updateDailyErrorStats($errorRecord);
        } catch (\Exception $e) {
            error_log("Error tracking error: " . $e->getMessage());
        }
    }
    
    private function updateDailyErrorStats($errorRecord) {
        $this->storage->update('daily', static function (array $stats) use ($errorRecord): array {
            $date = date('Y-m-d', $errorRecord['timestamp']);
            if (isset($stats[$date])) {
                $stats[$date]['errors'] = ($stats[$date]['errors'] ?? 0) + 1;
            }
            return $stats;
        });
    }
    
    public function getErrorStats($days = 30) {
        $errors = $this->storage->read('errors');
        $cutoffTime = time() - ($days * 24 * 60 * 60);
        
        $recentErrors = array_filter($errors, function($error) use ($cutoffTime) {
            return $error['timestamp'] >= $cutoffTime;
        });
        
        $overview = $this->getOverviewStats($days);
        $errorRate = $overview['total_visits'] > 0 ? (count($recentErrors) / $overview['total_visits']) * 100 : 0;
        
        return [
            'total_errors' => count($recentErrors),
            'recent_errors' => array_slice(array_reverse($recentErrors), 0, 50),
            'error_rate' => round($errorRate, 2)
        ];
    }
    
    public function getErrorLogTail($lines = 100) {
        $logFile = __DIR__ . '/../../logs/error.log';
        
        if (!file_exists($logFile)) {
            return [];
        }
        
        $file = new \SplFileObject($logFile, 'r');
        $file->seek(PHP_INT_MAX);
        $lastLine = $file->key();
        $startLine = max(0, $lastLine - $lines);
        
        $logLines = [];
        $file->seek($startLine);
        
        while (!$file->eof()) {
            $line = trim($file->fgets());
            if (!empty($line)) {
                $logLines[] = [
                    'line' => $line,
                    'timestamp' => time() // Could parse from log format if needed
                ];
            }
        }
        
        return array_reverse($logLines);
    }
}
