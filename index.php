<?php
require_once __DIR__ . '/php/session_bootstrap.php';
hcimlab_start_session();
require_once __DIR__ . '/php/hcimlab_sso.php';

$baseUrl = rtrim(hcimlab_sso_config()['base_url'], '/');
$canonicalPath = parse_url($baseUrl . '/index.php', PHP_URL_PATH);
$requestPath = isset($_SERVER['REQUEST_URI']) ? parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
if ($canonicalPath && $requestPath && $requestPath !== $canonicalPath) {
    $queryString = isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? ('?' . $_SERVER['QUERY_STRING']) : '';
    header('Location: ' . $baseUrl . '/index.php' . $queryString);
    exit;
}

if (!isset($_SESSION['USERID'])) {
    header('Location: ' . $baseUrl . '/login.php');
    exit;
}

if (isset($_POST['logout'])) {
    header('Location: logout.php');
    exit;
}

require_once __DIR__ . '/php/connect_db.php';

$username = isset($_SESSION['USERNAME']) ? (string)$_SESSION['USERNAME'] : 'User';

if (!isset($mysqli) || !($mysqli instanceof mysqli)) {
    http_response_code(503);
    $dbError = isset($db_connection_error) ? (string)$db_connection_error : 'Database connection failed.';
    $dbErrorCode = (int)($db_connection_error_code ?? 0);
    $dbAdvice = match ($dbErrorCode) {
        1045, 1698 => 'DBユーザーの認証に失敗しています。php/connect_db.phpの接続ユーザー・パスワードと、DB側の認証方式・接続権限を確認してください。',
        1044 => '指定したデータベースへのアクセス権限がありません。接続ユーザーと対象DBの権限を確認してください。',
        1049 => '指定したデータベースが見つかりません。DB名が正しいか、対象DBが作成済みかを確認してください。',
        2002, 2003 => 'DBサーバーへ接続できません。ホスト・ポート・ソケットと、DBサーバーの稼働状態を確認してください。',
        default => 'php/connect_db.phpとOK_CORE_DB_*の接続設定を確認してください。',
    };
    ?>
    <!doctype html>
    <html lang="ja">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>OK-Core</title>
        <link rel="stylesheet" href="css/ok-core.css?v=<?php echo (int)filemtime(__DIR__ . '/css/ok-core.css'); ?>">
        <script src="js/ui-language.js?v=<?php echo (int)filemtime(__DIR__ . '/js/ui-language.js'); ?>"></script>
    </head>
    <body class="auth-page">
        <main class="auth-box">
            <h1>OK-Core</h1>
            <label class="language-control">
                <span data-i18n>言語</span>
                <select id="language-toggle">
                    <option value="ja">日本語</option>
                    <option value="en">English</option>
                </select>
            </label>
            <p data-i18n>ログインセッションは確認できていますが、データベースへの接続に失敗しました。</p>
            <pre><?php echo htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8'); ?></pre>
            <p data-i18n><?php echo htmlspecialchars($dbAdvice, ENT_QUOTES, 'UTF-8'); ?></p>
        </main>
    </body>
    </html>
    <?php
    exit;
}
?>
<!doctype html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OK-Core</title>
    <link rel="stylesheet" href="css/organizational-network.css?v=<?php echo (int)filemtime(__DIR__ . '/css/organizational-network.css'); ?>">
    <link rel="stylesheet" href="css/organizational-map.css?v=<?php echo (int)filemtime(__DIR__ . '/css/organizational-map.css'); ?>">
    <link rel="stylesheet" href="css/ok-core.css?v=<?php echo (int)filemtime(__DIR__ . '/css/ok-core.css'); ?>">
    <script src="js/ui-language.js?v=<?php echo (int)filemtime(__DIR__ . '/js/ui-language.js'); ?>"></script>
    <script src="js/jquery-1.8.2.min.js"></script>
    <script src="js/jquery-ui.min.js"></script>
    <script src="js/vis-network.min.js"></script>
</head>
<body class="ok-core-app">
    <header class="app-header">
        <div class="brand-block">
            <div class="app-title">OK-Core</div>
            <div class="app-subtitle" data-i18n>Knowledge Fragmentを組織知へ持ち上げるための整理・議論・連結化環境</div>
        </div>
        <div class="session-block">
            <label class="language-control">
                <span data-i18n>言語</span>
                <select id="language-toggle">
                    <option value="ja">日本語</option>
                    <option value="en">English</option>
                </select>
            </label>
            <span class="session-user"><?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?></span>
            <form method="post">
                <button type="submit" name="logout" class="secondary-button" data-i18n>ログアウト</button>
            </form>
        </div>
    </header>

    <main id="organizational_container" class="ok-main">
        <section class="toolbar-band">
            <div class="org-subtabs" role="tablist" aria-label="組織知マップ" data-i18n-attrs="aria-label">
                <button type="button" id="org-tab-cooperation" class="org-subtab is-active" role="tab" aria-selected="true" aria-controls="org-tabpanel-cooperation" data-i18n>共同化</button>
                <button type="button" id="org-tab-combination" class="org-subtab" role="tab" aria-selected="false" aria-controls="org-tabpanel-combination" data-i18n>連結化</button>
            </div>
            <form id="group_select_form" class="group_select_form" action="javascript:void(0);">
                <label for="group_select" id="group_select_label" data-i18n>組織</label>
                <select id="group_select" name="group_select"></select>
                <span id="group_kf_status" class="group-kf-status" role="status" aria-live="polite"></span>
            </form>
        </section>

        <section id="org-tabpanel-cooperation" class="org-subtab-panel is-active ok-panel" role="tabpanel" aria-labelledby="org-tab-cooperation">
            <div id="myOrganizationalnetwork_area" class="network-area">
                <div id="buttoncluster" class="network-toolbar">
                    <button type="button" class="Organizational_network_button" id="organizational_ZoomIn" data-i18n>拡大</button>
                    <button type="button" class="Organizational_network_button" id="organizational_ZoomOut" data-i18n>縮小</button>
                    <div class="filter-toolbar">
                        <div class="source-filter" data-filter-scope="cooperation" aria-label="KFの産出元フィルター" data-i18n-attrs="aria-label">
                            <span class="filter-heading" data-i18n>産出元</span>
                            <button type="button" class="source-filter-btn is-active" data-source-filter="experience">experience</button>
                            <button type="button" class="source-filter-btn is-active" data-source-filter="discussion">discussion</button>
                        </div>
                        <div class="display-filter" data-filter-scope="cooperation" aria-label="組織知表示フィルター" data-i18n-attrs="aria-label">
                            <span class="filter-heading" data-i18n>表示</span>
                            <button type="button" class="display-filter-btn" data-display-filter="hide-organizational-knowledge" data-i18n>組織知</button>
                        </div>
                    </div>
                </div>

                <div id="t_Organizational_conmenu">
                    <ul>
                        <li><a href="javascript:void(0);" id="organizational_conmenu1" data-i18n>思考過程表出化マップを表示</a></li>
                        <li><a href="javascript:void(0);" id="organizational_conmenu6" style="display:none" data-i18n>編集する</a></li>
                        <li><a href="javascript:void(0);" id="organizational_conmenu5" style="display:none" data-i18n>削除する</a></li>
                        <li><a href="javascript:void(0);" id="organizational_conmenu4" data-i18n>キャンセル</a></li>
                    </ul>
                </div>

                <div id="myOrganizationalnetwork"></div>
            </div>

        </section>

        <section id="org-tabpanel-combination" class="org-subtab-panel ok-panel" role="tabpanel" aria-labelledby="org-tab-combination" hidden>
            <div id="shared_combination_overlay">
                <div class="comb-row">
                    <div class="comb-left">
                        <div class="comb-left-top">
                            <div id="knowledge_fragments_workspace" class="knowledge_fragments_workspace">
                                <div class="overlay-title">
                                    <span data-i18n>KF一覧</span>
                                    <div class="source-filter" data-filter-scope="fragments" aria-label="KF一覧フィルター" data-i18n-attrs="aria-label">
                                        <span class="filter-heading" data-i18n>産出元</span>
                                        <button type="button" class="source-filter-btn is-active" data-source-filter="experience">experience</button>
                                        <button type="button" class="source-filter-btn is-active" data-source-filter="discussion">discussion</button>
                                    </div>
                                    <div class="kfrag-action-group">
                                        <button type="button" id="kfrag-reset" class="kfrag-action-btn">Reset</button>
                                        <button type="button" id="kfrag-undo" class="kfrag-action-btn" disabled>Undo</button>
                                        <button type="button" id="kfrag-redo" class="kfrag-action-btn" disabled>Redo</button>
                                    </div>
                                </div>
                                <div class="knowledge-fragment-list"><div class="no-fragment-note" data-i18n>KFを読み込み中…</div></div>
                            </div>
                        </div>

                        <div class="overlay-input-area">
                            <div id="discussion_history_area" class="discussion_history_area">
                                <div class="overlay-title">
                                    <span class="title-text" data-i18n>議論履歴</span>
                                    <button type="button" id="fragment-discussed-toggle" class="fragment-discussed-btn" data-i18n>議論開始</button>
                                    <button type="button" id="discussion-refresh-button" class="discussion-refresh-button" aria-label="議論履歴を更新" title="議論履歴を更新" data-i18n-attrs="aria-label title">&#x21bb;</button>
                                    <button type="button" id="fragment-add-select-toggle" class="fragment-add-select-btn" aria-label="追加のKFを選択" data-i18n-attrs="aria-label">
                                        <span class="plus-icon" aria-hidden="true">+</span>
                                        <span class="tooltip" data-i18n>追加のKFを選択</span>
                                    </button>
                                </div>
                                <div id="fragment-selected-area" class="fragment-selected-area">
                                    <span class="selected-label" data-i18n>選択中のKF</span>
                                    <div id="fragment-selected-list" class="fragment-selected-list" aria-live="polite"></div>
                                </div>
                                <div class="discussion-board" id="discussion_board" data-user-name="<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>">
                                    <div class="message-list" id="discussion_message_list" aria-live="polite">
                                        <div class="discussion-placeholder" data-i18n>議論対象のKFを選択してください。</div>
                                    </div>
                                    <form id="discussion_post_form" class="post-form" action="javascript:void(0)" style="display:none;">
                                        <textarea id="discussion_input" class="post-input" rows="2" maxlength="255" placeholder="コメントを入力" data-i18n-attrs="placeholder"></textarea>
                                        <button type="submit" class="post-button" data-i18n>投稿</button>
                                    </form>
                                </div>
                            </div>

                            <div id="knowledge_register_area" class="knowledge_register_area">
                                <div class="overlay-title" data-i18n>組織知登録</div>
                                <form id="knowledge_register_form" class="knowledge_register_form" onsubmit="return false;">
                                    <div class="kra-row kra-top">
                                        <label for="kra_area_select" class="kra-label" data-i18n>追加する領域</label>
                                        <select id="kra_area_select" class="kra-control">
                                            <option value="知識関連" selected data-i18n>知識関連</option>
                                            <option value="研究方略関連" data-i18n>研究方略関連</option>
                                            <option value="その他" data-i18n>その他</option>
                                        </select>
                                    </div>
                                    <div class="kra-row kra-body">
                                        <div class="kra-section-title" data-i18n>知の内容</div>
                                        <label for="kra_knowledge_content" class="kra-label" data-i18n>要約</label>
                                        <textarea id="kra_knowledge_content" class="kra-control" rows="2" maxlength="255" placeholder="組織知として残したい知を一文で入力" data-i18n-attrs="placeholder"></textarea>
                                    </div>
                                    <div class="kra-row">
                                        <label for="kra_tacto_when" class="kra-label">When</label>
                                        <textarea id="kra_tacto_when" class="kra-control kra-structured-control" rows="2"></textarea>
                                    </div>
                                    <div class="kra-row">
                                        <label for="kra_tacto_what" class="kra-label">What</label>
                                        <textarea id="kra_tacto_what" class="kra-control kra-structured-control" rows="2"></textarea>
                                    </div>
                                    <div class="kra-row">
                                        <label for="kra_tacto_why" class="kra-label">Why</label>
                                        <textarea id="kra_tacto_why" class="kra-control kra-structured-control" rows="2"></textarea>
                                    </div>
                                    <div class="kra-row">
                                        <label for="kra_organizational_basis" class="kra-label" data-i18n>組織知化の根拠</label>
                                        <textarea id="kra_organizational_basis" class="kra-control kra-structured-control" rows="3"></textarea>
                                    </div>
                                    <div class="kra-row kra-comment">
                                        <label for="kra_comment_input" class="kra-label" data-i18n>補足コメント</label>
                                        <textarea id="kra_comment_input" class="kra-control" rows="2"></textarea>
                                    </div>
                                    <div class="kra-actions">
                                        <button type="submit" class="button4-seci kra-submit" id="kra-submit" data-i18n>登録</button>
                                    </div>
                                </form>
                                <div id="knowledge_register_feedback" class="knowledge_register_feedback"></div>
                            </div>
                        </div>
                    </div>

                    <div class="comb-right">
                        <div class="overlay-knowledge-tree">
                            <div class="overlay-title overlay-title-with-action">
                                <div class="kt-tree-heading">
                                    <span data-i18n>組織知ツリー</span>
                                    <span id="kt-knowledge-count" class="kt-knowledge-count" role="status" hidden></span>
                                </div>
                                <div class="filter-toolbar">
                                    <div class="source-filter" data-filter-scope="knowledge-tree" aria-label="組織知ツリーフィルター" data-i18n-attrs="aria-label">
                                        <span class="filter-heading" data-i18n>産出元</span>
                                        <button type="button" class="source-filter-btn is-active" data-source-filter="experience">experience</button>
                                        <button type="button" class="source-filter-btn is-active" data-source-filter="discussion">discussion</button>
                                    </div>
                                </div>
                                <button type="button" id="kt-add-node" class="kt-add-node-btn" aria-label="項目を追加" data-i18n-attrs="aria-label">+</button>
                            </div>
                            <div id="overlay_knowledge_tree" class="overlay_knowledge_tree"></div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <dialog id="process_others_network_container" class="process-map-dialog" aria-labelledby="others_conceptdisplay" oncontextmenu="return false;">
        <div id="othersProcessnetwork_area">
            <div id="process-map-toolbar" class="network-toolbar">
                <h2 id="others_conceptdisplay" data-i18n>思考過程表出化マップ</h2>
                <button type="button" class="thinkingProcess_network_button" id="process_ZoomIn" data-i18n>拡大</button>
                <button type="button" class="thinkingProcess_network_button" id="process_ZoomOut" data-i18n>縮小</button>
                <button type="button" class="thinkingProcess_network_button" id="process_Fit" data-i18n>全体表示</button>
                <button type="button" class="area_close" id="area_close" aria-label="思考過程マップを閉じる" autofocus data-i18n-attrs="aria-label">×</button>
            </div>
            <div id="others_process_status" role="status" aria-live="polite"></div>
            <div id="othersProcessnetwork"></div>
        </div>
    </dialog>

    <div id="trigger_display" class="compat-hidden"></div>
    <div id="lesson_display" class="compat-hidden"></div>
    <div id="ontology_feedback" class="compat-hidden"></div>
    <div id="labelselect" class="compat-hidden"></div>
    <div id="accordion_discussion" class="compat-hidden"></div>

    <dialog id="discussion-transcript-dialog" class="transcript-dialog" aria-labelledby="transcript-heading">
        <div class="transcript-shell">
            <header class="transcript-header">
                <div>
                    <h2 id="transcript-heading" data-i18n>議論の文字起こし</h2>
                    <p id="transcript-kf-title" class="transcript-kf-title"></p>
                </div>
                <button type="button" id="transcript-close" aria-label="文字起こしを閉じる" data-i18n-attrs="aria-label">×</button>
            </header>
            <div class="transcript-toolbar">
                <label for="transcript-session" data-i18n>セッション</label>
                <select id="transcript-session" disabled></select>
                <button type="button" id="transcript-jump" disabled data-i18n>KFに紐づく発言へ</button>
            </div>
            <p id="transcript-status" class="transcript-status" role="status" aria-live="polite"></p>
            <div id="transcript-scroll" class="transcript-scroll" tabindex="0" aria-label="セッションの文字起こし" data-i18n-attrs="aria-label">
                <ol id="transcript-utterances" class="transcript-utterances"></ol>
            </div>
            <footer class="transcript-footer">
                <button type="button" id="transcript-previous" disabled data-i18n>前の発言</button>
                <span id="transcript-page" aria-live="polite"></span>
                <button type="button" id="transcript-next" disabled data-i18n>次の発言</button>
            </footer>
        </div>
    </dialog>

    <script src="js/organizational-map.js?v=<?php echo (int)filemtime(__DIR__ . '/js/organizational-map.js'); ?>"></script>
    <link rel="stylesheet" href="css/source-context-viewer.css?v=<?php echo (int)filemtime(__DIR__ . '/css/source-context-viewer.css'); ?>">
    <script src="js/source-context-viewer.js?v=<?php echo (int)filemtime(__DIR__ . '/js/source-context-viewer.js'); ?>"></script>
    <script src="js/thinking-process-viewer.js?v=<?php echo (int)filemtime(__DIR__ . '/js/thinking-process-viewer.js'); ?>"></script>
    <script src="js/discussion-transcript-viewer.js?v=<?php echo (int)filemtime(__DIR__ . '/js/discussion-transcript-viewer.js'); ?>"></script>
    <script src="js/organizational-combination-tab.js?v=<?php echo (int)filemtime(__DIR__ . '/js/organizational-combination-tab.js'); ?>"></script>
</body>
</html>
