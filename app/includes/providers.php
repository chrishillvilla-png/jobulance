<?php

if (!defined('APP_SECURE')) {
    die('Direct access not allowed');
}

function getProviderBySlug($slug)
{
    $pdo = getJobulanceDB();

    $stmt = $pdo->prepare("
        SELECT *
        FROM providers
        WHERE slug = ?
        LIMIT 1
    ");

    $stmt->execute([$slug]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}