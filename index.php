<?php

declare(strict_types=1);

require_once __DIR__ . '/src/Support/SupportFormToken.php';

use DocKeeper\Support\SupportFormToken;

$config = require __DIR__ . '/config/app.php';
$support = is_array($config['support'] ?? null) ? $config['support'] : [];

$supportSecret = trim((string) ($support['form_secret'] ?? ''));
$supportEndpoint = (string) ($support['endpoint'] ?? '/dockeeper/send-email.php');
$supportEmail = (string) ($support['to_email'] ?? 'support@codexsphere.com');
$year = date('Y');

$pageTitle = 'DocKeeper — Secured file storage for modern apps';
$pageDescription = 'DocKeeper is a CodexSphere product for secured, fast, trusted file storage in modern apps.';
$logoAsset = 'public/dockeeper-round.png';

/* Absolute URLs for link previews, built from the current request. */
$forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
$scheme = in_array($forwardedProto, ['http', 'https'], true)
    ? $forwardedProto
    : ((isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ? 'https' : 'http');

$rawHost = trim((string) ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost')));
$host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $rawHost) ?: 'localhost';
$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
$baseDir = rtrim(dirname($scriptName), '/');
if ($baseDir === '.' || $baseDir === '') {
    $baseDir = '';
}
$baseUrl = $scheme . '://' . $host . $baseDir;
$logoUrl = $baseUrl . '/' . $logoAsset;
$pageUrl = $baseUrl . '/';

/*
 * Only a short-lived derived token is placed in the page. The real support
 * secret stays in server-side config/env and is never written to frontend JS.
 */
$formToken = $supportSecret !== ''
    ? SupportFormToken::issue($supportSecret)
    : SupportFormToken::issueSession();

/** HTML escape helper. */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Inline SVG icon for a supported file type. */
function fileIcon(string $type, string $glyph): string
{
    $class = 'file-icon file-icon--' . e(strtolower($type));
    $frame = '<path class="file-paper" d="M11 4h17l9 9v27a3 3 0 0 1-3 3H11a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3Z"/>'
        . '<path class="file-fold" d="M28 4v10h9"/>';

    $mark = match ($glyph) {
        'image' => '<circle class="file-mark" cx="20" cy="20" r="3"/>'
            . '<path class="file-mark" d="M13 34l7-8 5 5 4-4 7 8"/>',
        'pdf' => '<text class="file-text" x="24" y="33" text-anchor="middle">PDF</text>',
        'doc' => '<path class="file-mark" d="M16 22h16M16 28h16M16 34h10"/>',
        'slide' => '<path class="file-mark" d="M16 34v-7M23 34v-12M30 34v-16M14 36h20"/>',
        'text' => '<path class="file-mark" d="M16 21h16M16 27h16M16 33h11"/>',
        'zip' => '<path class="file-mark" d="M20 18v20M26 18v20M20 18h6M20 25h6M20 32h6"/>',
        default => '<path class="file-mark" d="M16 24h16"/>',
    };

    return '<svg class="' . $class . '" viewBox="0 0 48 48" aria-hidden="true">'
        . $frame . $mark . '</svg>';
}

$fileTypes = [
    ['type' => 'JPG',  'glyph' => 'image', 'note' => 'Everyday photos'],
    ['type' => 'JPEG', 'glyph' => 'image', 'note' => 'Classic photo format'],
    ['type' => 'PNG',  'glyph' => 'image', 'note' => 'Clean transparency'],
    ['type' => 'GIF',  'glyph' => 'image', 'note' => 'Short looping visuals'],
    ['type' => 'WEBP', 'glyph' => 'image', 'note' => 'Lightweight web images'],
    ['type' => 'PDF',  'glyph' => 'pdf',   'note' => 'Documents & receipts'],
    ['type' => 'DOC',  'glyph' => 'doc',   'note' => 'Classic Word files'],
    ['type' => 'DOCX', 'glyph' => 'doc',   'note' => 'Modern Word files'],
    ['type' => 'PPTX', 'glyph' => 'slide', 'note' => 'Slide decks'],
    ['type' => 'TXT',  'glyph' => 'text',  'note' => 'Plain text notes'],
    ['type' => 'ZIP',  'glyph' => 'zip',   'note' => 'Bundled files'],
];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="<?= e($pageDescription) ?>">
  <meta name="theme-color" content="#FFF6F2">
  <title><?= e($pageTitle) ?></title>

  <link rel="icon" type="image/png" href="public/dockeeper-round.png">
  <link rel="shortcut icon" type="image/png" href="public/dockeeper-round.png">
  <link rel="apple-touch-icon" href="public/dockeeper-round.png">

  <meta property="og:type" content="website">
  <meta property="og:title" content="<?= e($pageTitle) ?>">
  <meta property="og:description" content="<?= e($pageDescription) ?>">
  <meta property="og:image" content="<?= e($logoUrl) ?>">
  <meta property="og:url" content="<?= e($pageUrl) ?>">

  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= e($pageTitle) ?>">
  <meta name="twitter:description" content="<?= e($pageDescription) ?>">
  <meta name="twitter:image" content="<?= e($logoUrl) ?>">

  <link rel="stylesheet" href="assets/css/variables.css">
  <link rel="stylesheet" href="assets/css/styles.css">
  <link rel="stylesheet" href="assets/css/responsive.css">
  <script src="assets/js/landing.js" defer></script>
</head>
<body>
  <a class="skip-link" href="#main">Skip to content</a>

  <header class="site-header">
    <div class="container nav-shell">
      <a class="brand" href="./" aria-label="DocKeeper home">
        <img class="brand-mark" src="public/dockeeper-round.png" alt="DocKeeper logo" width="36" height="36">
        <span class="brand-name">DocKeeper</span>
      </a>

      <button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="primary-nav" aria-label="Toggle navigation">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
          <path d="M4 7h16M4 12h16M4 17h16"/>
        </svg>
      </button>

      <nav class="site-nav" id="primary-nav" aria-label="Primary navigation">
        <a class="nav-link" href="#features">Features</a>
        <a class="nav-link" href="#workflow">Workflow</a>
        <a class="nav-link" href="#files">Supported Files</a>
        <a class="nav-link" href="#support">Support</a>
        <a class="nav-cta" href="#workflow">See how it works</a>
      </nav>
    </div>
  </header>

  <main id="main">
    <!-- Hero -->
    <section class="hero">
      <div class="container hero-inner">
        <div class="hero-copy">
          <p class="eyebrow"><span class="eyebrow-dot"></span> A CodexSphere product</p>
          <h1>
            <span class="highlight">Secured</span>,
            <span class="underline">fast</span>, and
            <span class="highlight">trusted</span> file storage for modern apps.
          </h1>
          <p class="hero-lede">
            DocKeeper handles the unglamorous part of file handling: one clean upload,
            a safe folder, verified content, and a reference your application can use
            later. No exposed paths. No mystery errors.
          </p>
          <div class="hero-actions">
            <a class="btn btn-primary" href="#workflow">
              Start with the flow
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M5 12h14M13 6l6 6-6 6"/>
              </svg>
            </a>
            <a class="btn btn-secondary" href="#files">See supported files</a>
          </div>
          <p class="hero-note">Built for coursework, portfolios, internal tools, and small production apps.</p>
        </div>

        <div class="hero-visual" aria-label="Conceptual file record preview">
          <div class="preview-card">
            <div class="preview-top">
              <span class="preview-dots" aria-hidden="true"><i></i><i></i><i></i></span>
              <span class="preview-title">FILE REFERENCE</span>
            </div>
            <div class="preview-body">
              <div class="preview-row">
                <span class="preview-label">Folder</span>
                <span class="preview-value">invoices / 2026</span>
              </div>
              <div class="preview-row">
                <span class="preview-label">Format</span>
                <span class="preview-value">PDF · application/pdf</span>
              </div>
              <div class="preview-row">
                <span class="preview-label">Size</span>
                <span class="preview-value">184 KB</span>
              </div>
              <div class="preview-row">
                <span class="preview-label">Access</span>
                <span class="preview-pill">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20 6L9 17l-5-5"/>
                  </svg>
                  Verified &amp; scoped
                </span>
              </div>
            </div>
            <div class="preview-foot">
              <span>Internal disk paths stay private.</span>
              <span class="verified-badge">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <rect x="5" y="10" width="14" height="10" rx="2"/>
                  <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                </svg>
                Safe by default
              </span>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Trust & adoption -->
    <section class="trust-strip" aria-label="Adoption and reliability">
      <div class="container trust-inner">
        <div class="proof">
          <span class="proof-count">100+</span>
          <p class="proof-text">builders &amp; alumni teams use <b>DocKeeper</b>security-list for coursework, portfolios, internal tools, and small production apps.</p>
        </div>
        <div class="security-card">
          <div class="security-head">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M12 3l8 3v6c0 5-3.4 8.2-8 9-4.6-.8-8-4-8-9V6l8-3z"/>
              <path d="M9 12l2 2 4-4"/>
            </svg>
            Security &amp; Reliability
          </div>
          <ul class="security-list">
            <li>Variable size limits</li>
            <li>Extension + MIME verification</li>
            <li>Path traversal protection</li>
            <li>Isolated storage</li>
          </ul>
        </div>
      </div>
    </section>

    <!-- Features -->
    <section class="section" id="features">
      <div class="container">
        <div class="section-head">
          <p class="section-kicker">What it does</p>
          <h2 class="section-title">Small surface area. Fewer surprises.</h2>
          <p class="section-lede">DocKeeper keeps file handling contained: accept the upload, inspect it, file it away, and return a reference your app controls.</p>
        </div>

        <div class="feature-list">
          <article class="feature">
            <div class="feature-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 16V4M7 9l5-5 5 5"/>
                <path d="M5 15v4a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-4"/>
              </svg>
            </div>
            <h3>Send a file, get a reference</h3>
            <p>One multipart upload carries the file and its destination folder. Your app gets metadata back — never a server path.</p>
          </article>

          <article class="feature">
            <div class="feature-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 3l7 3v5c0 4.5-2.8 7.6-7 8.5-4.2-.9-7-4-7-8.5V6l7-3z"/>
                <path d="M9 12l2 2 4-5"/>
              </svg>
            </div>
            <h3>Check what actually arrived</h3>
            <p>Extension checks are paired with content-based MIME detection. A renamed file cannot coast through on a friendly filename.</p>
          </article>

          <article class="feature">
            <div class="feature-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z"/>
                <path d="M3 11h18"/>
              </svg>
            </div>
            <h3>Folders stay separate</h3>
            <p>Every lookup is scoped to a normalized target directory. Files cannot quietly drift into another team's folder.</p>
          </article>

          <article class="feature">
            <div class="feature-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="16" rx="2"/>
                <path d="M7 9h4M7 13h10M7 17h6"/>
                <path d="M17 8l2 2-2 2"/>
              </svg>
            </div>
            <h3>Failures read clearly</h3>
            <p>Bad input, wrong credentials, missing records, and server faults each return a predictable, documented shape.</p>
          </article>
        </div>
      </div>
    </section>

    <!-- Workflow -->
    <section class="section section--ivory" id="workflow">
      <div class="container">
        <div class="section-head">
          <p class="section-kicker">Simple flow</p>
          <h2 class="section-title">From upload to safe retrieval.</h2>
          <p class="section-lede">The example below is conceptual on purpose. It shows the handoff without exposing service routes or credentials.</p>
        </div>

        <div class="flow-wrap">
          <div class="flow-diagram">
            <div class="flow-node">
              <span class="flow-node-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                  <rect x="3" y="4" width="18" height="16" rx="2"/>
                  <path d="M3 9h18M7 6.5h.01M10 6.5h.01"/>
                </svg>
              </span>
              <span>Client App<small>sends file + folder</small></span>
            </div>
            <span class="flow-arrow" aria-hidden="true">→</span>
            <div class="flow-node">
              <span class="flow-node-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                  <rect x="5" y="10" width="14" height="10" rx="2"/>
                  <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                </svg>
              </span>
              <span>Storage Service<small>validates &amp; files</small></span>
            </div>
            <span class="flow-arrow" aria-hidden="true">→</span>
            <div class="flow-node">
              <span class="flow-node-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                  <ellipse cx="12" cy="6" rx="7" ry="3"/>
                  <path d="M5 6v12c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 12c0 1.7 3.1 3 7 3s7-1.3 7-3"/>
                </svg>
              </span>
              <span>Safe Directory<small>file + metadata</small></span>
            </div>
          </div>

          <div class="flow-tabs" role="tablist" aria-label="Workflow steps">
            <button class="flow-tab" type="button" role="tab" data-workflow-tab="send" aria-selected="true">1. Send</button>
            <button class="flow-tab" type="button" role="tab" data-workflow-tab="store" aria-selected="false" tabindex="-1">2. Store</button>
            <button class="flow-tab" type="button" role="tab" data-workflow-tab="serve" aria-selected="false" tabindex="-1">3. Retrieve</button>
          </div>

          <div class="flow-panel" role="tabpanel" data-workflow-panel="send">
            <div class="flow-copy">
              <h3>Send the file and its folder</h3>
              <p>The upload carries the binary plus a target directory. The directory is normalized before anything touches disk.</p>
              <span class="flow-hint">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M20 6L9 17l-5-5"/>
                </svg>
                No keys or service routes shown
              </span>
            </div>
            <div class="code-card">
              <div class="code-head"><span>Conceptual request</span><span class="code-tag">illustrative</span></div>
              <pre class="code-body">{
  <span class="key">"file"</span>: <span class="str">"receipt.png"</span>,
  <span class="key">"target_dir"</span>: <span class="str">"invoices/2026"</span>
}</pre>
            </div>
          </div>

          <div class="flow-panel" role="tabpanel" data-workflow-panel="store" hidden>
            <div class="flow-copy">
              <h3>Validate, then file it away</h3>
              <p>Size, extension, and detected content type are checked. The file lands under the configured storage root with a server-generated name.</p>
              <span class="flow-hint">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M20 6L9 17l-5-5"/>
                </svg>
                Metadata only, no disk path
              </span>
            </div>
            <div class="code-card">
              <div class="code-head"><span>Conceptual result</span><span class="code-tag">illustrative</span></div>
              <pre class="code-body">{
  <span class="key">"reference"</span>: <span class="str">"FR-8f3c92"</span>,
  <span class="key">"target_dir"</span>: <span class="str">"invoices/2026"</span>,
  <span class="key">"mime_type"</span>: <span class="str">"image/png"</span>,
  <span class="key">"size_bytes"</span>: 68412
}</pre>
            </div>
          </div>

          <div class="flow-panel" role="tabpanel" data-workflow-panel="serve" hidden>
            <div class="flow-copy">
              <h3>Retrieve through a signed link</h3>
              <p>Later, the app exchanges the reference for a signed file link. The browser receives the binary with its content type and length; the disk path stays private.</p>
              <span class="flow-hint">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M20 6L9 17l-5-5"/>
                </svg>
                Path checks run again
              </span>
            </div>
            <div class="code-card">
              <div class="code-head"><span>Conceptual result</span><span class="code-tag">illustrative</span></div>
              <pre class="code-body">{
  <span class="key">"reference"</span>: <span class="str">"FR-8f3c92"</span>,
  <span class="key">"access"</span>: <span class="str">"signed file link"</span>
  <span class="comment">// streamed inline or as an attachment</span>
}</pre>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Supported files -->
    <section class="section" id="files">
      <div class="container">
        <div class="section-head">
          <p class="section-kicker">Supported files</p>
          <h2 class="section-title">The formats teams actually send.</h2>
          <p class="section-lede">Each file is checked by extension and by what the bytes say it is. One limit keeps the service predictable.</p>
        </div>

        <div class="file-band">
          <div class="file-meta">
            <p><b>10+</b> accepted formats, verified on arrival.</p>
            <span class="limit-badge">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 3v4M5 7l2 2M19 7l-2 2M4 13h4M16 13h4"/>
                <circle cx="12" cy="13" r="5"/>
              </svg>
              Configurable size limit
            </span>
          </div>

          <ul class="file-grid">
            <?php foreach ($fileTypes as $file): ?>
              <li class="file-chip">
                <?= fileIcon($file['type'], $file['glyph']) ?>
                <span>
                  <span class="file-name"><?= e($file['type']) ?></span>
                  <span class="file-note"><?= e($file['note']) ?></span>
                </span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    </section>

    <!-- Support -->
    <section class="section section--ivory" id="support">
      <div class="container support-grid">
        <div class="support-copy">
          <p class="section-kicker">Support</p>
          <h2>Questions from a real person.</h2>
          <p>Tell us what you are building and where the file flow is getting awkward. We read every message and reply with something useful.</p>
          <ul class="support-points">
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20 6L9 17l-5-5"/>
              </svg>
              Upload and validation questions
            </li>
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20 6L9 17l-5-5"/>
              </svg>
              Hosting and subfolder setup
            </li>
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20 6L9 17l-5-5"/>
              </svg>
              File format and size edge cases
            </li>
          </ul>
          <div class="privacy-inline">
            Your email and message are used only to answer your support request.
            <button type="button" data-privacy-open>Read the privacy note</button>.
          </div>
        </div>

        <div class="support-form-card">
          <form class="support-form"
                data-support-form
                data-endpoint="<?= e($supportEndpoint) ?>"
                data-token="<?= e($formToken) ?>"
                novalidate>
            <div class="field-row">
              <div class="field">
                <label for="support-name">Name</label>
                <input id="support-name" name="name" type="text" autocomplete="name" placeholder="Ada Lovelace" required>
              </div>
              <div class="field">
                <label for="support-email">Email</label>
                <input id="support-email" name="email" type="email" autocomplete="email" placeholder="ada@example.com" required>
              </div>
            </div>
            <div class="field">
              <label for="support-subject">Subject</label>
              <input id="support-subject" name="subject" type="text" placeholder="Question about uploads" required>
            </div>
            <div class="field">
              <label for="support-message">Message</label>
              <textarea id="support-message" name="message" placeholder="What are you building, and what is getting stuck?" required></textarea>
            </div>
            <div class="form-footer">
              <button class="btn btn-primary btn-submit" type="submit" data-submit-button>
                <span data-submit-label>Send message</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M5 12h14M13 6l6 6-6 6"/>
                </svg>
              </button>
              <p class="form-status" data-form-status role="status" aria-live="polite"></p>
            </div>
          </form>
        </div>
      </div>
    </section>
  </main>

  <footer class="site-footer" id="privacy">
    <div class="container">
      <div class="footer-top">
        <div class="footer-brand">
          <a class="brand" href="./" aria-label="DocKeeper home">
            <img class="brand-mark" src="public/dockeeper-round.png" alt="DocKeeper logo" width="36" height="36">
            <span class="brand-name">DocKeeper</span>
          </a>
          <p>Secured, fast, trusted file storage for modern apps. A small service that does one job carefully.</p>
        </div>
        <div class="footer-links">
          <h3>Explore</h3>
          <ul>
            <li><a href="#features">Features</a></li>
            <li><a href="#workflow">Workflow</a></li>
            <li><a href="#files">Supported Files</a></li>
            <li><a href="#support">Support</a></li>
          </ul>
        </div>
        <div class="footer-links">
          <h3>Privacy &amp; contact</h3>
          <ul>
            <li><button type="button" data-privacy-open>Privacy Policy</button></li>
            <li><a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a></li>
            <li><a href="https://codexsphere.com" target="_blank" rel="noopener">A CodexSphere Product</a></li>
          </ul>
        </div>
      </div>
      <div class="footer-bottom">
        <span>© <span data-current-year><?= e($year) ?></span> DocKeeper. All rights reserved.</span>
        <span>Made for people who ship things.</span>
      </div>
    </div>
  </footer>

  <div class="privacy-backdrop" data-privacy-backdrop hidden></div>
  <aside class="privacy-drawer" id="privacy-drawer" role="dialog" aria-modal="true" aria-labelledby="privacy-title" hidden>
    <div class="drawer-head">
      <h2 id="privacy-title">Privacy Policy</h2>
      <button class="drawer-close" type="button" data-privacy-close aria-label="Close privacy policy">×</button>
    </div>
    <div class="drawer-body">
      <h3>What we receive</h3>
      <p>When you use the support form, we receive the name, email address, subject, and message you choose to send.</p>

      <h3>How we use it</h3>
      <p>Submitted email addresses and support messages are used solely to respond to your support inquiry. We do not use them for marketing lists, and we do not sell or share them with third parties except where the law requires it.</p>

      <h3>How long we keep it</h3>
      <p>Support details are kept only as long as needed to resolve the conversation and maintain a basic record of what was answered. Old inquiries are removed or anonymized when they are no longer useful.</p>

      <h3>Your choices</h3>
      <p>You can ask for access to, correction of, or deletion of your support details by emailing <a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a>. We will respond as soon as we reasonably can.</p>

      <h3>File data</h3>
      <p>Files stored through DocKeeper remain in the configured storage area with metadata in the application database. The support form is separate from file storage and does not grant access to stored files.</p>
    </div>
    <div class="drawer-foot">
      Questions about this note? Email <a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a>.
    </div>
  </aside>
</body>
</html>
