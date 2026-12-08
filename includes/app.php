<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

date_default_timezone_set('Asia/Manila');
$scriptDirectory = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
$scriptDirectory = preg_replace('~/(?:admin|backend)$~', '', $scriptDirectory) ?: '';
if (!defined('APP_BASE_URL')) define('APP_BASE_URL', rtrim($scriptDirectory, '/'));

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
  $https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
  session_set_cookie_params([
    'httponly' => true,
    'secure' => $https,
    'samesite' => 'Lax',
    'path' => '/',
  ]);
  session_start();
}

// ---------------------------------------------------------------------------
// Pure output helpers
// ---------------------------------------------------------------------------

function h(mixed $value): string {
  return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ---------------------------------------------------------------------------
// Database access
// ---------------------------------------------------------------------------

function app_db(): mysqli {
  global $conn;
  return $conn;
}

// ---------------------------------------------------------------------------
// CSRF protection
// ---------------------------------------------------------------------------

function csrf_token(): string {
  if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
  return $_SESSION['csrf_token'];
}

function csrf_field(): string {
  return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function require_csrf(): void {
  $given = (string)($_POST['csrf_token'] ?? '');
  if ($given === '' || !hash_equals(csrf_token(), $given)) {
    http_response_code(403);
    exit('This form expired. Go back, reload the page, and try again.');
  }
}

// ---------------------------------------------------------------------------
// HTTP helpers
// ---------------------------------------------------------------------------

function redirect(string $location): never {
  header('Location: ' . $location, true, 303);
  exit;
}

// ---------------------------------------------------------------------------
// Flash messages
// ---------------------------------------------------------------------------

function flash(string $kind, string $message): void {
  $_SESSION['flash'] = ['kind' => $kind, 'message' => $message];
}

function take_flash(): ?array {
  $value = $_SESSION['flash'] ?? null;
  unset($_SESSION['flash']);
  return is_array($value) ? $value : null;
}

function flash_markup(?array $message = null): string {
  $message ??= take_flash();
  if (!$message) return '';
  $class = ($message['kind'] ?? '') === 'success' ? 'notice notice--success' : 'notice notice--error';
  return '<p class="' . $class . '" role="status">' . h($message['message'] ?? '') . '</p>';
}

// ---------------------------------------------------------------------------
// Form input helpers
// ---------------------------------------------------------------------------

/** Edge wrapper — reads directly from $_POST. */
function post_value(string $name, int $max = 1000): string {
  $value = trim((string)($_POST[$name] ?? ''));
  if (mb_strlen($value, 'UTF-8') > $max) throw new InvalidArgumentException('One of the form fields is too long.');
  return $value;
}

function remember_form_input(string $form): void {
  $values = [];
  foreach ($_POST as $key => $value) {
    if (in_array($key, ['csrf_token', 'action', '_return'], true) || str_contains(strtolower((string)$key), 'password') || str_starts_with((string)$key, '_')) continue;
    if (is_string($value) || is_int($value) || is_float($value)) $values[$key] = (string)$value;
  }
  $_SESSION['old_form_input'][$form] = $values;
}

function pull_form_input(string $form): array {
  $values = $_SESSION['old_form_input'][$form] ?? [];
  unset($_SESSION['old_form_input'][$form]);
  return is_array($values) ? $values : [];
}

function clear_form_input(string $form): void {
  unset($_SESSION['old_form_input'][$form]);
}

// ---------------------------------------------------------------------------
// Officer authentication gate
// ---------------------------------------------------------------------------

function require_officer(bool $approver = true): array {
  if (empty($_SESSION['officer_person_id'])) redirect(site_url('admin/login.php'));
  $stmt = app_db()->prepare(
    'SELECT oa.person_id, oa.email, p.first_name, p.last_name, m.role_id, r.name AS role_name, r.can_approve
       FROM officer_account oa
       JOIN member m ON m.person_id = oa.person_id
       JOIN person p ON p.person_id = m.person_id
       JOIN role r ON r.role_id = m.role_id
      WHERE oa.person_id = ? AND oa.is_active = 1 AND m.is_active = 1 LIMIT 1'
  );
  $personId = (int)$_SESSION['officer_person_id'];
  $stmt->bind_param('i', $personId);
  $stmt->execute();
  $officer = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  if (!$officer || ($approver && !(bool)$officer['can_approve'])) {
    unset($_SESSION['officer_person_id']);
    session_regenerate_id(true);
    redirect(site_url('admin/login.php'));
  }
  return $officer;
}

// ---------------------------------------------------------------------------
// URL helpers
// ---------------------------------------------------------------------------

function site_url(string $path = ''): string {
  return APP_BASE_URL . '/' . ltrim($path, '/');
}

function set_error(string $message): never {
  flash('error', $message);
  $return = (string)($_POST['_return'] ?? site_url('index.php'));
  if (!str_starts_with($return, APP_BASE_URL . '/') || str_contains($return, "\r") || str_contains($return, "\n")) $return = site_url('index.php');
  redirect($return);
}

// ---------------------------------------------------------------------------
// Domain helpers
// ---------------------------------------------------------------------------

function active_recruitment_settings(): ?array {
  $result = app_db()->query('SELECT * FROM recruitment_settings WHERE settings_id = 1 LIMIT 1');
  $settings = $result->fetch_assoc();
  return $settings ?: null;
}

function available_stock(int $itemId, bool $lock = false): ?int {
  $suffix = $lock ? ' FOR UPDATE' : '';
  if ($lock) {
    // Lock the underlying item row so concurrent approvals serialize before stock is checked.
    $stmt = app_db()->prepare('SELECT item_id FROM item WHERE item_id = ? AND is_active = 1 FOR UPDATE');
    $stmt->bind_param('i', $itemId);
    $stmt->execute();
    $itemExists = $stmt->get_result()->fetch_row();
    $stmt->close();
    if (!$itemExists) return null;
  }
  $stmt = app_db()->prepare('SELECT quantity_available FROM v_item_stock WHERE item_id = ? AND is_active = 1' . ($lock ? '' : $suffix));
  $stmt->bind_param('i', $itemId);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  return $row ? (int)$row['quantity_available'] : null;
}

// ---------------------------------------------------------------------------
// Pure validation helpers
// ---------------------------------------------------------------------------

function request_reference(): string {
  return 'HYG-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(16)));
}

function valid_student_number(string $value): bool {
  return (bool)preg_match('/^\d{4}-\d{5}-[A-Z]{2}-\d$/i', $value);
}

function valid_date(string $value): bool {
  $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
  return $date !== false && $date->format('Y-m-d') === $value;
}

function request_status_label(string $status): string {
  return match ($status) {
    'pending' => 'Pending', 'approved' => 'Approved', 'picked_up' => 'Picked up',
    'rejected' => 'Declined', 'completed' => 'Returned / completed', default => 'Unknown',
  };
}

// ---------------------------------------------------------------------------
// Render helpers — return HTML strings
// ---------------------------------------------------------------------------

function tool_image_path(array $item): ?string {
  $path = (string)($item['image_path'] ?? '');
  if (preg_match('~^assets/img/tools/[a-z0-9_-]+\.svg$~i', $path) && is_file(dirname(__DIR__) . '/' . $path)) return $path;
  if (preg_match('~^uploads/[a-f0-9]{32}\.(?:jpg|jpeg|png|webp)$~i', $path) && is_file(dirname(__DIR__) . '/' . $path)) return $path;
  $name = strtolower((string)($item['name'] ?? ''));
  foreach (['multimeter','soldering','drill','torque','crimper','heatgun','goggles','pla','heatshrink','zipties','tape','epoxy'] as $stem) {
    if (str_contains($name, $stem)) return 'assets/img/tools/' . $stem . '.svg';
  }
  return null;
}

function tool_card(array $item): string {
  $image = tool_image_path($item);
  $free = max(0, (int)($item['quantity_available'] ?? 0));
  $total = max(0, (int)($item['quantity_total'] ?? 0));
  $unit = (string)($item['unit_label'] ?? ((($item['item_type'] ?? '') === 'tool') ? 'units' : 'items'));
  $out = $free <= 0;
  $pegs = '';
  for ($i = 0; $i < min(12, $total); $i++) $pegs .= '<span class="peg' . ($i >= $free ? ' is-off' : '') . '"></span>';
  return '<li class="card tool' . ($out ? ' is-out' : '') . '">'
    . '<div class="tool__art">' . ($image ? '<img src="' . h(site_url($image)) . '" alt="" loading="lazy">' : '<span aria-hidden="true">⚙</span>') . '</div>'
    . '<div class="tool__meta"><span class="badge">' . h($item['category_name'] ?? 'Equipment') . '</span><span class="t-small muted">' . (($item['item_type'] ?? '') === 'tool' ? 'Tool' : 'Consumable') . '</span></div>'
    . '<h3>' . h($item['name'] ?? '') . '</h3>'
    . '<p class="tool__use">' . h($item['description'] ?? '') . '</p>'
    . '<p class="tool__stock"><span class="pegs" aria-hidden="true">' . $pegs . '</span>' . ($out ? 'None available now' : h($free . ' of ' . $total . ' ' . $unit . ' available now')) . '</p>'
    . ($out ? '<span class="btn btn--secondary" aria-disabled="true">Unavailable</span>' : '<a class="btn btn--primary" href="' . h(site_url('reserve.php?item=' . (int)$item['item_id'])) . '">Reserve this item</a>')
    . '</li>';
}

/**
 * Strip a rich-text post body down to a safe allowlist of HTML.
 * Accepts the tags the editor produces; removes everything else.
 * Inline styles and event attributes are always stripped.
 */
function sanitise_post_html(string $html): string {
  if ($html === '') return '';

  // Tags whose content is kept verbatim (the tag itself is stripped, the text survives).
  $keepText = ['span', 'div', 'section', 'article', 'header', 'footer', 'aside', 'nav', 'main'];

  // Fully allowed block tags (no attributes except the ones we white-list below).
  $blockTags = ['p', 'h2', 'h3', 'h4', 'blockquote', 'ul', 'ol', 'li', 'br', 'hr', 'figure', 'figcaption'];

  // Fully allowed inline tags.
  $inlineTags = ['strong', 'b', 'em', 'i', 'u', 's', 'sup', 'sub', 'code', 'mark'];

  // Tags allowed with restricted attributes.
  $restrictedTags = ['a', 'img'];

  $allowed = array_merge($blockTags, $inlineTags, $restrictedTags);

  // Load via DOMDocument so we don't need a third-party library.
  $doc = new DOMDocument('1.0', 'UTF-8');
  // Suppress parse warnings from imperfect HTML; use the HTML5 meta so UTF-8 characters survive.
  @$doc->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

  $removeNodes = [];
  $traverse = function (DOMNode $node) use (&$traverse, $allowed, $keepText, $doc, &$removeNodes): void {
    foreach (iterator_to_array($node->childNodes ?? new DOMNodeList()) as $child) {
      if ($child->nodeType === XML_TEXT_NODE) continue;
      if ($child->nodeType !== XML_ELEMENT_NODE) { $removeNodes[] = $child; continue; }
      $tag = strtolower($child->nodeName);
      if (!in_array($tag, $allowed, true)) {
        if (in_array($tag, $keepText, true)) {
          // unwrap: move children before this node then remove it
          while ($child->firstChild) $child->parentNode->insertBefore($child->firstChild, $child);
          $removeNodes[] = $child;
        } else {
          $removeNodes[] = $child;
        }
        continue;
      }
      // Strip all attributes except those explicitly allowed.
      $attrsToRemove = [];
      if ($child->hasAttributes()) {
        foreach ($child->attributes as $attr) $attrsToRemove[] = $attr->name;
      }
      foreach ($attrsToRemove as $attrName) {
        if ($tag === 'a' && $attrName === 'href') continue;
        if ($tag === 'img' && in_array($attrName, ['src', 'alt', 'width', 'height', 'loading'], true)) continue;
        if ($tag === 'img' && $attrName === 'class' && preg_match('/^[\w\s-]+$/', (string)$child->getAttribute('class'))) continue;
        $child->removeAttribute($attrName);
      }
      // Sanitise href: allow only http/https/mailto and relative paths.
      if ($tag === 'a' && $child->hasAttribute('href')) {
        $href = trim($child->getAttribute('href'));
        if (!preg_match('~^(https?://|mailto:|/)~i', $href)) $child->removeAttribute('href');
        else $child->setAttribute('rel', 'noopener noreferrer');
      }
      // Sanitise img src: only allow relative uploads/ paths or http/https URLs.
      if ($tag === 'img' && $child->hasAttribute('src')) {
        $src = trim($child->getAttribute('src'));
        if (!preg_match('~^(https?://|uploads/)~i', $src)) $child->removeAttribute('src');
        // Ensure a (possibly empty) alt attribute always exists.
        if (!$child->hasAttribute('alt')) $child->setAttribute('alt', '');
      }
      $traverse($child);
    }
  };

  $body = $doc->getElementsByTagName('body')->item(0);
  if ($body) $traverse($body);
  foreach ($removeNodes as $node) { if ($node->parentNode) $node->parentNode->removeChild($node); }

  // Extract the inner HTML of <body>.
  $out = '';
  if ($body) foreach ($body->childNodes as $child) $out .= $doc->saveHTML($child);
  return trim($out);
}

function post_card(array $post): string {
  $date = !empty($post['published_at']) ? date('j M Y', strtotime((string)$post['published_at'])) : '';
  $image = (string)($post['cover_image'] ?? '');
  $safeImage = preg_match('~^uploads/[a-f0-9_-]+\.(?:jpg|jpeg|png|webp)$~i', $image) ? $image : '';

  $rawPreview = trim((string)($post['summary'] ?? '')) !== '' ? (string)$post['summary'] : (string)($post['body'] ?? '');
  $cleanPreview = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($rawPreview), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
  $excerpt = mb_strimwidth($cleanPreview, 0, 170, '…', 'UTF-8');

  return '<li class="card news-card">'
    . ($safeImage !== '' ? '<img class="post-cover-small" src="' . h(site_url($safeImage)) . '" alt="' . h($post['cover_alt'] ?? '') . '" loading="lazy">' : '')
    . '<p class="t-label">' . h($post['category'] ?? 'News') . ($date ? ' · ' . h($date) : '') . '</p>'
    . '<h3><a href="' . h(site_url('article.php?id=' . (int)$post['post_id'])) . '">' . h($post['title'] ?? '') . '</a></h3>'
    . '<p>' . h($excerpt) . '</p>'
    . '<a class="card__go" href="' . h(site_url('article.php?id=' . (int)$post['post_id'])) . '">Read story <span aria-hidden="true">→</span></a>'
    . '</li>';
}

/**
 * Render a post body for display.
 * New posts store sanitised HTML; legacy posts store plain text.
 * Detects plain-text bodies (no block-level tags) and converts them on the fly.
 */
function render_post_body(string $body): string {
  if ($body === '') return '';
  if (!preg_match('/<(p|h[2-4]|ul|ol|blockquote|figure)\b/i', $body)) {
    // Legacy plain text — convert to paragraphs, then escape.
    $paras = preg_split('/\n{2,}/', trim($body));
    return implode('', array_map(fn($p) => '<p>' . nl2br(htmlspecialchars($p, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>', $paras));
  }
  return $body; // already sanitised HTML from the rich-text editor
}
