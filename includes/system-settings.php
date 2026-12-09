<?php

// ==========================================
// ĐỌC CẤU HÌNH HỆ THỐNG TỪ DATABASE
// ==========================================

function getSystemSettings(PDO $pdo): array
{
    $settings = [

        'site_name' => 'Campus Lost & Found',

        'university_name' => 'Đại học Quy Nhơn',

        'support_email' => '',

        'content_rules' =>
            'Đăng tin trung thực, không xâm phạm quyền riêng tư.',

        'max_post_images' => '5',

        'max_image_size_mb' => '5',

        'notification_enabled' => '1',

        'notify_pending_post' => '1',

        'notify_dispute' => '1',

        'notify_moderation' => '1'

    ];

    $statement = $pdo->query(

        "SELECT setting_key, setting_value

         FROM system_settings"

    );

    while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {

        $settings[$row['setting_key']] =
            $row['setting_value'];

    }

    // Bảo đảm không vượt giới hạn đặc tả

    $settings['max_post_images'] = max(

        1,

        min(5, (int)$settings['max_post_images'])

    );

    $settings['max_image_size_mb'] = max(

        1,

        min(5, (int)$settings['max_image_size_mb'])

    );

    return $settings;
}

// ==========================================
// KIỂM TRA THÔNG BÁO TÙY CHỌN
// ==========================================

function isOptionalNotificationEnabled(

    array $settings,

    string $key

): bool
{
    return

        ($settings['notification_enabled'] ?? '1') === '1'

        &&

        ($settings[$key] ?? '1') === '1';
}