<?php
if (!defined('MB_RUNNING')) exit;

class Notification
{
    /**
     * Create a new notification
     *
     * @param int $recipientId - User ID of the recipient
     * @param string $recipientType - 'merchant' or 'customer'
     * @param string $notificationType - Type of notification (e.g., 'scheduled_order_placed')
     * @param string $title - Notification title
     * @param string $message - Notification message
     * @param int|null $orderId - Related order ID, if applicable
     * @param string|null $actionUrl - URL to redirect to when clicked
     * @param string|null $icon - Icon class or emoji
     * @param string $priority - 'low', 'normal', 'high', 'urgent'
     * @param array|string $metadata - Additional context data
     * @param string|null $expiresAt - When notification should be auto-removed
     * @return int|false Notification ID on success, false on failure
     */
    public static function create($recipientId, $recipientType, $notificationType, $title, $message, $orderId = null, $actionUrl = null, $icon = null, $priority = 'normal', $metadata = [], $expiresAt = null)
    {
        try {
            $db = App::getInstance()->db;
            
            // Generate UUID
            $uuid = self::generateUUID();
            
            // Ensure metadata is JSON string
            if (is_array($metadata)) {
                $metadata = json_encode($metadata);
            } elseif (empty($metadata)) {
                $metadata = '{}';
            }

            // Validate priority
            $validPriorities = ['low', 'normal', 'high', 'urgent'];
            if (!in_array($priority, $validPriorities)) {
                $priority = 'normal';
            }

            // Validate recipient type
            $validTypes = ['merchant', 'customer', 'courier'];
            if (!in_array($recipientType, $validTypes)) {
                return false;
            }

            $stmt = $db->prepare(
                "INSERT INTO neighborhub_notifications 
                (uuid, recipient_id, recipient_type, notification_type, order_id, title, message, action_url, icon, priority, metadata, expires_at, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())"
            );

            $result = $stmt->execute([
                $uuid,
                $recipientId,
                $recipientType,
                $notificationType,
                $orderId,
                $title,
                $message,
                $actionUrl,
                $icon,
                $priority,
                $metadata,
                $expiresAt
            ]);

            if ($result) {
                return $db->lastInsertId();
            }
            return false;
        } catch (Exception $e) {
            error_log("Notification::create() error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get notifications for a user
     *
     * @param int $recipientId - User ID
     * @param string $recipientType - 'merchant' or 'customer'
     * @param string $status - 'unread', 'read', 'dismissed', 'archived', or 'all'
     * @param int $limit - Number of notifications to return
     * @param int $offset - Offset for pagination
     * @return array Array of notifications
     */
    public static function getForUser($recipientId, $recipientType, $status = 'unread', $limit = 50, $offset = 0)
    {
        try {
            $db = App::getInstance()->db;
                        
            if ($status === 'all') {
                $stmt = $db->prepare(
                    "SELECT * FROM neighborhub_notifications 
                    WHERE recipient_id = ? AND recipient_type = ?
                    ORDER BY created_at DESC, id DESC
                    LIMIT ? OFFSET ?"
                );
                $stmt->execute([$recipientId, $recipientType, $limit, $offset]);
            } else {
                $stmt = $db->prepare(
                    "SELECT * FROM neighborhub_notifications 
                    WHERE recipient_id = ? AND recipient_type = ? AND status = ?
                    ORDER BY created_at DESC, id DESC
                    LIMIT ? OFFSET ?"
                );
                $stmt->execute([$recipientId, $recipientType, $status, $limit, $offset]);
            }

            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return $result;
        } catch (Exception $e) {
            error_log("Notification::getForUser() error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get unread notification count for a user
     *
     * @param int $recipientId - User ID
     * @param string $recipientType - 'merchant' or 'customer'
     * @return int Count of unread notifications
     */
    public static function getUnreadCount($recipientId, $recipientType)
    {
        try {
            $db = App::getInstance()->db;
            $stmt = $db->prepare(
                "SELECT COUNT(*) as count FROM neighborhub_notifications 
                WHERE recipient_id = ? AND recipient_type = ? AND status = 'unread'"
            );
            $stmt->execute([$recipientId, $recipientType]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result['count'] ?? 0;
        } catch (Exception $e) {
            error_log("Notification::getUnreadCount() error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Mark a notification as read
     *
     * @param int $notificationId
     * @return bool
     */
    public static function getCountByStatus($recipientId, $recipientType, $status = 'all')
    {
        try {
            $db = App::getInstance()->db;
            
            if ($status === 'all') {
                $stmt = $db->prepare(
                    "SELECT COUNT(*) as count FROM neighborhub_notifications 
                    WHERE recipient_id = ? AND recipient_type = ?"
                );
                $stmt->execute([$recipientId, $recipientType]);
            } else {
                $stmt = $db->prepare(
                    "SELECT COUNT(*) as count FROM neighborhub_notifications 
                    WHERE recipient_id = ? AND recipient_type = ? AND status = ?"
                );
                $stmt->execute([$recipientId, $recipientType, $status]);
            }
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result['count'] ?? 0;
        } catch (Exception $e) {
            error_log("Notification::getCountByStatus() error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Mark a notification as read
     *
     * @param int $notificationId
     * @return bool
     */
    public static function markAsRead($notificationId)
    {
        try {
            $db = App::getInstance()->db;
            $stmt = $db->prepare(
                "UPDATE neighborhub_notifications 
                SET status = 'read', read_at = NOW()
                WHERE id = ?"
            );
            return $stmt->execute([$notificationId]);
        } catch (Exception $e) {
            error_log("Notification::markAsRead() error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Mark all notifications as read for a user
     *
     * @param int $recipientId
     * @param string $recipientType
     * @return bool
     */
    public static function markAllAsRead($recipientId, $recipientType)
    {
        try {
            $db = App::getInstance()->db;
            $stmt = $db->prepare(
                "UPDATE neighborhub_notifications 
                SET status = 'read', read_at = NOW()
                WHERE recipient_id = ? AND recipient_type = ? AND status = 'unread'"
            );
            return $stmt->execute([$recipientId, $recipientType]);
        } catch (Exception $e) {
            error_log("Notification::markAllAsRead() error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Dismiss a notification
     *
     * @param int $notificationId
     * @return bool
     */
    public static function dismiss($notificationId)
    {
        try {
            $db = App::getInstance()->db;
            $stmt = $db->prepare(
                "UPDATE neighborhub_notifications 
                SET status = 'dismissed', dismissed_at = NOW()
                WHERE id = ?"
            );
            return $stmt->execute([$notificationId]);
        } catch (Exception $e) {
            error_log("Notification::dismiss() error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete a notification
     *
     * @param int $notificationId
     * @return bool
     */
    public static function delete($notificationId)
    {
        try {
            $db = App::getInstance()->db;
            $stmt = $db->prepare("DELETE FROM neighborhub_notifications WHERE id = ?");
            return $stmt->execute([$notificationId]);
        } catch (Exception $e) {
            error_log("Notification::delete() error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get a single notification by ID
     *
     * @param int $notificationId
     * @return array|null
     */
    public static function getById($notificationId)
    {
        try {
            $db = App::getInstance()->db;
            $stmt = $db->prepare("SELECT * FROM neighborhub_notifications WHERE id = ?");
            $stmt->execute([$notificationId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Notification::getById() error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Delete expired notifications (older than 30 days)
     *
     * @return int Number of deleted notifications
     */
    public static function cleanupExpired()
    {
        try {
            $db = App::getInstance()->db;
            
            // Delete notifications that have an expires_at date in the past
            $stmt = $db->prepare(
                "DELETE FROM neighborhub_notifications 
                WHERE expires_at IS NOT NULL AND expires_at < NOW()"
            );
            $stmt->execute();
            
            return $db->affected_rows;
        } catch (Exception $e) {
            error_log("Notification::cleanupExpired() error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Generate a UUID
     *
     * @return string
     */
    private static function generateUUID()
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }
}
?>
