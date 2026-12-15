<?php

/**
 * Kiểm tra quyền bổ sung bằng chứng của người gửi yêu cầu.
 *
 * Không cho phép bổ sung khi yêu cầu đã kết thúc
 * hoặc đang thực hiện trao trả.
 */

function getSupplementPermission(
    PDO $pdo,
    int $requestId,
    int $userId
): array {

    $statement = $pdo->prepare(

        "SELECT

            r.id,

            r.status,

            r.requester_id,

            p.status AS post_status,

            p.is_hidden,

            p.deleted_at

         FROM requests r

         INNER JOIN posts p
            ON p.id = r.post_id

         WHERE r.id = ?

         AND r.requester_id = ?

         LIMIT 1"

    );

    $statement->execute([
        $requestId,
        $userId
    ]);

    $request = $statement->fetch(PDO::FETCH_ASSOC);

    $denied = [
        'allowed' => false,
        'message' => ''
    ];

    if (!$request) {

        return $denied;

    }

    // Chỉ bổ sung trong quá trình xác minh.
    if (!in_array(

        $request['status'],

        ['processing', 'disputed'],

        true

    )) {

        return $denied;

    }

    // Không bổ sung cho bài đăng không còn hợp lệ.
    if (

        $request['deleted_at'] !== null

        || (int) $request['is_hidden'] === 1

        || !in_array(

            $request['post_status'],

            ['searching', 'finding_owner'],

            true

        )

    ) {

        return $denied;

    }

    // Tìm thông báo yêu cầu bổ sung gần nhất.
    $statement = $pdo->prepare(

        "SELECT id, message, created_at

         FROM notifications

         WHERE request_id = ?

         AND user_id = ?

         AND notification_type = 'evidence_required'

         ORDER BY id DESC

         LIMIT 1"

    );

    $statement->execute([
        $requestId,
        $userId
    ]);

    $notification = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$notification) {

        return $denied;

    }

    // Kiểm tra người dùng đã bổ sung cho thông báo này chưa.
    $marker = '[supplement:'
        . (int) $notification['id']
        . ']';

    $statement = $pdo->prepare(

        "SELECT id

         FROM request_history

         WHERE request_id = ?

         AND actor_id = ?

         AND action = 'supplement_evidence'

         AND note LIKE ?

         LIMIT 1"

    );

    $statement->execute([

        $requestId,

        $userId,

        $marker . '%'

    ]);

    if ($statement->fetchColumn()) {

        return $denied;

    }

    return [

        'allowed' => true,

        'notification_id' => (int) $notification['id'],

        'message' => $notification['message'],

        'created_at' => $notification['created_at']

    ];

}