<?php

use ChurchCRM\dto\SystemURLs;
use ChurchCRM\Utils\CSRFUtils;
use ChurchCRM\Utils\InputUtils;

require SystemURLs::getDocumentRoot() . '/Include/Header.php';

$query = $query ?? [];
$cacheProblem = $cacheProblem ?? null;
$alertType = 'success';
$alertText = '';
$saved = (string) ($query['saved'] ?? '');

if ($saved === 'feeds') {
    $added = InputUtils::filterInt($query['added'] ?? 0);
    $skipped = InputUtils::filterInt($query['skipped'] ?? 0);
    if ($skipped > 0) {
        $alertType = 'warning';
        $alertText = sprintf(gettext('%d calendars are saved. %d lines were skipped: a line needs a name, an http(s) link and an optional colour.'), $added, $skipped);
    } else {
        $alertText = sprintf(gettext('%d calendars are saved.'), $added);
    }
} elseif ($saved === 'settings') {
    $alertText = gettext('The download settings are saved. The list of calendars was left as it was.');
} elseif ((string) ($query['deleted'] ?? '') === '1') {
    $alertText = gettext('The calendar was removed.');
} elseif ((string) ($query['refreshed'] ?? '') === 'ok') {
    $alertText = gettext('The calendar was downloaded.');
} elseif ((string) ($query['refreshed'] ?? '') === 'failed') {
    $alertType = 'danger';
    $alertText = gettext('The calendar could not be read. The reason is in the State column.');
}
?>

<?php if ($cacheProblem !== null) { ?>
  <div class="alert alert-danger" role="alert">
    <div class="fw-bold mb-1">
      <i class="fa-solid fa-triangle-exclamation me-2"></i><?= gettext('The calendars are off: the cache directory cannot be used') ?>
    </div>
    <div><?= InputUtils::escapeHTML($cacheProblem) ?></div>
    <div class="form-text">
      <?= gettext('Until the directory is fixed, no link is downloaded, nothing is cached, and no calendar is added to the calendar page.') ?>
    </div>
  </div>
<?php } ?>

<?php if ($alertText !== '') { ?>
  <div class="alert alert-<?= $alertType ?>" role="status"><?= InputUtils::escapeHTML($alertText) ?></div>
<?php } ?>

<div class="card mb-3">
  <div class="card-header">
    <h3 class="card-title"><i class="fa-solid fa-calendar-days me-2"></i><?= gettext('Calendars') ?></h3>
  </div>

  <?php if ($feeds === []) { ?>
    <div class="card-body text-secondary">
      <?= gettext('No iCal link has been added yet. Paste the private link of a calendar below: the calendar then appears in the calendar sidebar as a read-only calendar.') ?>
    </div>
  <?php } else { ?>
    <div class="table-responsive">
      <table class="table table-vcenter card-table">
        <thead>
          <tr>
            <th><?= gettext('Name') ?></th>
            <th><?= gettext('Link') ?></th>
            <th><?= gettext('Downloaded') ?></th>
            <th><?= gettext('State') ?></th>
            <th class="w-1"></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($feeds as $feed) { ?>
          <tr>
            <td>
              <span class="d-inline-block rounded-circle me-2"
                    style="width: .85rem; height: .85rem; background-color: #<?= InputUtils::escapeAttribute($feed['color']) ?>"></span>
              <?= InputUtils::escapeHTML($feed['name']) ?>
            </td>
            <td><code><?= InputUtils::escapeHTML($feed['maskedUrl']) ?></code></td>
            <td class="text-secondary">
              <?= $feed['updatedAt'] === null
                  ? gettext('Never')
                  : InputUtils::escapeHTML(date('Y-m-d H:i', $feed['updatedAt'])) ?>
            </td>
            <td>
              <?php if ($feed['error'] === null) { ?>
                <span class="badge bg-success-lt"><?= gettext('Readable') ?></span>
              <?php } else { ?>
                <span class="badge bg-danger-lt"><?= gettext('Failed') ?></span>
                <div class="small text-danger"><?= InputUtils::escapeHTML($feed['error']) ?></div>
              <?php } ?>
            </td>
            <td class="text-end">
              <form method="post" action="<?= SystemURLs::getRootPath() ?>/plugins/ical-feeds/feed">
                <?= CSRFUtils::getTokenInputField() ?>
                <input type="hidden" name="key" value="<?= InputUtils::escapeAttribute($feed['key']) ?>">
                <button type="submit" name="action" value="refresh" class="btn btn-sm btn-outline-secondary">
                  <?= gettext('Refresh') ?>
                </button>
                <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger">
                  <?= gettext('Remove') ?>
                </button>
              </form>
            </td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
  <?php } ?>
</div>

<div class="card">
  <div class="card-header">
    <h3 class="card-title"><i class="fa-solid fa-link me-2"></i><?= gettext('Add or replace the list') ?></h3>
  </div>
  <div class="card-body">
    <form method="post" action="<?= SystemURLs::getRootPath() ?>/plugins/ical-feeds/save">
      <?= CSRFUtils::getTokenInputField() ?>

      <div class="mb-3">
        <label class="form-label" for="icalFeedList"><?= gettext('One calendar per line: Name | private link | colour') ?></label>
        <textarea id="icalFeedList" name="feeds" class="form-control font-monospace" rows="6"
                  placeholder="Youth | https://calendar.google.com/calendar/ical/…/basic.ics | #91CAF9"></textarea>
        <div class="form-text">
          <?= gettext('Saving a list replaces the calendars above, so include the ones you want to keep. An empty field leaves the list untouched.') ?>
          <?= gettext('A link is stored as it is, shown masked, and never written to a log.') ?>
        </div>
      </div>

      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label" for="icalFeedCacheMinutes"><?= gettext('Cache lifetime (minutes)') ?></label>
          <input type="number" class="form-control" id="icalFeedCacheMinutes" name="cacheMinutes" min="1" max="1440"
                 value="<?= InputUtils::escapeAttribute((string) $cacheMinutes) ?>">
          <div class="form-text"><?= gettext('One download serves every viewer for this long.') ?></div>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="icalFeedTimeout"><?= gettext('Download timeout (seconds)') ?></label>
          <input type="number" class="form-control" id="icalFeedTimeout" name="timeoutSeconds" min="3" max="60"
                 value="<?= InputUtils::escapeAttribute((string) $timeoutSeconds) ?>">
          <div class="form-text"><?= gettext('After this wait the last downloaded copy is used.') ?></div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary mt-3"><?= gettext('Save') ?></button>
    </form>
  </div>
</div>

<?php
require SystemURLs::getDocumentRoot() . '/Include/Footer.php';
