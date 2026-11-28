<?php
/**
 * Live Post / Page / Theme Preview Renderer
 */

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/core/Database.php';
require_once dirname(__DIR__) . '/core/Auth.php';
require_once dirname(__DIR__) . '/core/Helpers.php';
require_once dirname(__DIR__) . '/core/Blog.php';
require_once dirname(__DIR__) . '/core/Themes.php';
require_once dirname(__DIR__) . '/core/Payments.php';
require_once dirname(__DIR__) . '/core/BloggerTemplateEngine.php';

Auth::startSession();
Database::getConnection();
$user = Auth::user();
if (!$user) {
    header('Location: ' . Helpers::adminUrl());
    exit;
}

$blogId = (int)($_REQUEST['blog_id'] ?? 0);
$blog = $blogId > 0 ? Blog::getBlogById($blogId) : Blog::getPrimaryBlog();
if (!$blog) $blog = Blog::getPrimaryBlog();

// Allow temporary theme preview overrides via GET
if (!empty($_GET['theme_id'])) {
    $t = Themes::getTheme((string)$_GET['theme_id']);
    $blog['theme_id'] = $t['id'];
    $blog['theme_config_arr'] = $t['defaults'];
}

$isPreview = true;
$GLOBALS['shb_is_preview'] = true;
$commentFlash = '';
$adjacent = ['older' => null, 'newer' => null];
$comments = [];
$bannerText = '';
$currentPage = 1;
$totalPages = 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['preview_title'])) {
    $viewMode = ($_POST['preview_type'] ?? 'post') === 'page' ? 'page' : 'post';
    $singlePost = [
        'id' => 0,
        'title' => trim((string)$_POST['preview_title']) ?: 'Başlıksız Yayın',
        'content' => (string)($_POST['preview_content'] ?? ''),
        'labels' => trim((string)($_POST['preview_labels'] ?? '')),
        'location' => (string)($_POST['preview_location'] ?? ''),
        'search_description' => '',
        'excerpt' => '',
        'author_name' => $user['name'],
        'published_at' => date('Y-m-d H:i:s'),
        'allow_comments' => 'disallow',
        'comment_count' => 0,
        'type' => $viewMode,
        'slug' => 'onizleme'
    ];
    $pageTitle = 'Önizleme: ' . $singlePost['title'];
    $metaDesc = '';
    $posts = [];
} elseif (!empty($_GET['post_id'])) {
    $singlePost = Blog::getPostById((int)$_GET['post_id']);
    if ($singlePost) {
        $viewMode = $singlePost['type'] === 'page' ? 'page' : 'post';
        $pageTitle = 'Önizleme: ' . $singlePost['title'];
        $metaDesc = $singlePost['search_description'] ?: '';
        $posts = [];
    } else {
        $viewMode = '404';
        $pageTitle = 'Bulunamadı';
        $metaDesc = '';
        $posts = [];
    }
} else {
    $viewMode = 'home';
    $pageTitle = 'Tema Önizleme - ' . $blog['title'];
    $metaDesc = $blog['description'];
    $posts = Blog::getPosts((int)$blog['id'], ['type' => 'post', 'status' => 'published', 'limit' => 5]);
    $singlePost = null;
}

$GLOBALS['shb_current_post'] = $singlePost;

if (empty($_GET['theme_id']) && Blog::setting($blog, 'use_custom_template', 0)) {
    require_once dirname(__DIR__) . '/templates/gadgets.php';
    echo BloggerTemplateEngine::render((string)Blog::setting($blog, 'custom_template_xml', ''), [
        'blog' => $blog,
        'viewMode' => $viewMode,
        'posts' => $posts,
        'singlePost' => $singlePost,
        'adjacent' => $adjacent,
        'comments' => $comments,
        'pageTitle' => $pageTitle,
        'metaDesc' => $metaDesc,
        'bannerText' => $bannerText,
        'currentPage' => $currentPage,
        'totalPages' => $totalPages,
        'isPreview' => $isPreview,
    ]);
    exit;
}

require dirname(__DIR__) . '/templates/blog_layout.php';
