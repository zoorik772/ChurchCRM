<?php

use ChurchCRM\dto\SystemURLs;
use ChurchCRM\Utils\CSRFUtils;
use ChurchCRM\Utils\InputUtils;

require SystemURLs::getDocumentRoot() . '/Include/Header.php';

$messengerLabels = [
    'ready' => gettext('Ready'),
    'no-address' => gettext('No identifier on the person card'),
    'not-linked' => gettext('Not linked to the church bot yet'),
    'invalid-target' => gettext('The identifier cannot be used'),
    'sent' => gettext('Sent'),
    'blocked' => gettext('No open chat with the church bot'),
    'failed' => gettext('Not delivered'),
    'noPeople' => gettext('The cart is empty: add people to the cart first.'),
    'sentCount' => gettext('Sent'),
    'skippedCount' => gettext('Not reachable'),
    'failedCount' => gettext('Not delivered'),
    'reportTitle' => gettext('Delivery report'),
    'missingFields' => gettext('No one is reachable there yet: create the person custom fields below in Admin → Person Custom Fields (Text Field, 50 characters), or fill the matching fields on the person card'),
    'working' => gettext('Sending, please wait…'),
    'refreshing' => gettext('Reading the bot chats…'),
    'testing' => gettext('Testing the connection…'),
];
?>

<?php if (!$isConfigured) { ?>
  <div class="alert alert-warning">
    <i class="fa-solid fa-key me-2"></i>
    <?= gettext('No bot token is saved yet. Open Plugins → Messenger, paste the Telegram, MAX or VKontakte token, save and enable the plugin.') ?>
    <a href="<?= SystemURLs::getRootPath() ?>/plugins/management" class="alert-link"><?= gettext('Open plugin settings') ?></a>
  </div>
<?php } ?>

<div id="messengerFields" class="alert alert-info d-none"></div>

<div class="card mb-3">
  <div class="card-header">
    <h3 class="card-title"><i class="fa-solid fa-comment-dots me-2"></i><?= gettext('Message to the cart') ?></h3>
  </div>
  <div class="card-body">
    <div class="mb-3">
      <label class="form-label" for="messengerText"><?= gettext('Message text') ?></label>
      <textarea id="messengerText" class="form-control" rows="6" maxlength="4000"
                placeholder="<?= gettext('The text each person receives as a private message from the church bot') ?>"></textarea>
      <div class="form-text"><?= gettext('One private message per person. The message is not posted anywhere publicly.') ?></div>
    </div>

    <div class="mb-3">
      <div class="form-label"><?= gettext('Send to') ?></div>
      <div class="d-flex flex-wrap gap-3">
        <?php foreach ($channels as $channel) {
            $disabled = !$channel['enabled'] || !$channel['ready'];
            ?>
          <div class="form-check">
            <input class="form-check-input messenger-channel" type="checkbox" value="<?= InputUtils::escapeAttribute($channel['id']) ?>"
                   id="channel-<?= InputUtils::escapeAttribute($channel['id']) ?>" <?= $disabled ? 'disabled' : 'checked' ?>>
            <label class="form-check-label" for="channel-<?= InputUtils::escapeAttribute($channel['id']) ?>">
              <?= InputUtils::escapeHTML($channel['label']) ?>
              <?php if (!$channel['ready']) { ?>
                <span class="text-body-secondary">(<?= gettext('no bot token') ?>)</span>
              <?php } elseif (!$channel['enabled']) { ?>
                <span class="text-body-secondary">(<?= gettext('switched off in the plugin settings') ?>)</span>
              <?php } ?>
            </label>
          </div>
        <?php } ?>
      </div>
    </div>

    <div class="btn-group flex-wrap">
      <button type="button" id="messengerSend" class="btn btn-primary">
        <i class="fa-solid fa-paper-plane me-2"></i><?= gettext('Send') ?>
      </button>
      <button type="button" id="messengerBindings" class="btn btn-outline-info">
        <i class="fa-solid fa-arrows-rotate me-2"></i><?= gettext('Refresh linked chats') ?>
      </button>
      <button type="button" id="messengerTest" class="btn btn-outline-secondary">
        <i class="fa-solid fa-plug me-2"></i><?= gettext('Test connection') ?>
      </button>
    </div>
    <div class="form-text mt-2">
      <?= sprintf(gettext('Up to %d people per sending.'), $maxRecipients) ?>
    </div>
  </div>
</div>

<div class="card mb-3">
  <div class="card-header d-flex justify-content-between align-items-center">
    <h3 class="card-title"><i class="fa-solid fa-users me-2"></i><?= gettext('Who receives it') ?></h3>
    <span class="badge bg-secondary" id="messengerPeopleCount">0</span>
  </div>
  <div class="table-responsive">
    <table class="table table-sm table-vcenter mb-0">
      <thead>
        <tr>
          <th><?= gettext('Person') ?></th>
          <?php foreach ($channels as $channel) { ?>
            <th><?= InputUtils::escapeHTML($channel['label']) ?></th>
          <?php } ?>
        </tr>
      </thead>
      <tbody id="messengerPeople"></tbody>
    </table>
  </div>
</div>

<div class="card d-none" id="messengerReportCard">
  <div class="card-header">
    <h3 class="card-title"><i class="fa-solid fa-clipboard-check me-2"></i><?= gettext('Delivery report') ?></h3>
  </div>
  <div class="card-body">
    <div id="messengerSummary" class="mb-3"></div>
    <div class="table-responsive">
      <table class="table table-sm table-vcenter mb-0">
        <thead>
          <tr>
            <th><?= gettext('Person') ?></th>
            <th><?= gettext('Messenger') ?></th>
            <th><?= gettext('Result') ?></th>
            <th><?= gettext('Details') ?></th>
          </tr>
        </thead>
        <tbody id="messengerReport"></tbody>
      </table>
    </div>
  </div>
</div>

<script nonce="<?= SystemURLs::getCSPNonce() ?>">
  window.CRM.messenger = {
    labels: <?= json_encode($messengerLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    endpoints: {
      state: '<?= SystemURLs::getRootPath() ?>/plugins/messenger/api/state',
      send: '<?= SystemURLs::getRootPath() ?>/plugins/messenger/api/send',
      bindings: '<?= SystemURLs::getRootPath() ?>/plugins/messenger/api/bindings',
      test: '<?= SystemURLs::getRootPath() ?>/plugins/messenger/api/test'
    },
    csrf: '<?= CSRFUtils::generateToken() ?>'
  };
</script>
<script nonce="<?= SystemURLs::getCSPNonce() ?>">
  (function () {
    const labels = window.CRM.messenger.labels;
    const endpoints = window.CRM.messenger.endpoints;
    const badgeClass = {
      ready: 'bg-success',
      sent: 'bg-success',
      'no-address': 'bg-secondary',
      'not-linked': 'bg-warning',
      'invalid-target': 'bg-warning',
      blocked: 'bg-danger',
      failed: 'bg-danger'
    };

    function badge(status, detail) {
      const span = document.createElement('span');
      span.className = 'badge ' + (badgeClass[status] || 'bg-secondary');
      span.textContent = labels[status] || status;
      if (detail) {
        span.title = detail;
      }

      return span;
    }

    function renderState(data) {
      const body = document.getElementById('messengerPeople');
      body.innerHTML = '';
      document.getElementById('messengerPeopleCount').textContent = data.people.length;

      const fields = document.getElementById('messengerFields');
      const missingFields = Array.isArray(data.missingFields) ? data.missingFields : [];
      if (missingFields.length > 0) {
        fields.classList.remove('d-none');
        fields.textContent = labels.missingFields + ': ' + missingFields.join(', ');
      } else {
        fields.classList.add('d-none');
      }

      data.people.forEach(function (person) {
        const row = document.createElement('tr');
        const name = document.createElement('td');
        name.textContent = person.name;
        row.appendChild(name);

        Object.keys(person.addresses).forEach(function (channelId) {
          const address = person.addresses[channelId];
          const cell = document.createElement('td');
          const value = document.createElement('code');
          value.textContent = address.value || '—';
          cell.appendChild(value);
          if (address.status !== 'ready') {
            cell.appendChild(document.createTextNode(' '));
            cell.appendChild(badge(address.status, address.detail));
          }
          row.appendChild(cell);
        });

        body.appendChild(row);
      });

      if (data.people.length === 0) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.className = 'text-body-secondary';
        cell.colSpan = (Array.isArray(data.channels) ? data.channels.length : 0) + 1;
        cell.textContent = labels.noPeople;
        row.appendChild(cell);
        body.appendChild(row);
      }
    }

    function renderReport(data) {
      const summary = document.getElementById('messengerSummary');
      summary.innerHTML = '';
      [
        [labels.sentCount, data.summary.sent, 'bg-success'],
        [labels.skippedCount, data.summary.skipped, 'bg-warning'],
        [labels.failedCount, data.summary.failed, 'bg-danger']
      ].forEach(function (item) {
        const span = document.createElement('span');
        span.className = 'badge fs-6 me-2 ' + item[2];
        span.textContent = item[0] + ': ' + item[1];
        summary.appendChild(span);
      });

      const body = document.getElementById('messengerReport');
      body.innerHTML = '';
      data.report.forEach(function (entry) {
        const row = document.createElement('tr');
        [entry.name, entry.channel].forEach(function (text) {
          const cell = document.createElement('td');
          cell.textContent = text;
          row.appendChild(cell);
        });

        const result = document.createElement('td');
        result.appendChild(badge(entry.status, ''));
        row.appendChild(result);

        const detail = document.createElement('td');
        detail.className = 'text-body-secondary';
        detail.textContent = entry.detail || '';
        row.appendChild(detail);

        body.appendChild(row);
      });

      document.getElementById('messengerReportCard').classList.remove('d-none');
    }

    async function post(url, payload) {
      const response = await fetch(url, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-Token': window.CRM.messenger.csrf
        },
        body: JSON.stringify(payload || {})
      });
      const data = await response.json().catch(function () {
        return {};
      });

      return { ok: response.ok, data: data };
    }

    async function loadState() {
      try {
        const response = await fetch(endpoints.state, { headers: { 'Accept': 'application/json' } });
        const data = await response.json().catch(function () {
          return null;
        });
        if (!response.ok || !data || !Array.isArray(data.people)) {
          window.CRM.notify((data && data.message) || labels.failed, { type: 'error' });
          return;
        }
        renderState(data);
      } catch (error) {
        window.CRM.notify(error.message, { type: 'error' });
      }
    }

    document.getElementById('messengerSend').addEventListener('click', async function () {
      const button = this;
      const text = document.getElementById('messengerText').value.trim();
      const channels = Array.prototype.slice
        .call(document.querySelectorAll('.messenger-channel:checked'))
        .map(function (input) {
          return input.value;
        });

      button.disabled = true;
      window.CRM.notify(labels.working, { type: 'info', delay: 4000 });

      try {
        const result = await post(endpoints.send, { text: text, channels: channels });
        if (!result.ok || !result.data.success) {
          window.CRM.notify(result.data.message || labels.failed, { type: 'error' });
          return;
        }
        renderReport(result.data);
        window.CRM.notify(labels.reportTitle, { type: 'success' });
        await loadState();
      } catch (error) {
        window.CRM.notify(error.message, { type: 'error' });
      } finally {
        button.disabled = false;
      }
    });

    document.getElementById('messengerBindings').addEventListener('click', async function () {
      const button = this;
      button.disabled = true;
      window.CRM.notify(labels.refreshing, { type: 'info', delay: 4000 });

      try {
        const result = await post(endpoints.bindings, {});
        window.CRM.notify(result.data.message || labels.failed, { type: result.ok ? 'success' : 'error' });
        await loadState();
      } catch (error) {
        window.CRM.notify(error.message, { type: 'error' });
      } finally {
        button.disabled = false;
      }
    });

    document.getElementById('messengerTest').addEventListener('click', async function () {
      const button = this;
      button.disabled = true;
      window.CRM.notify(labels.testing, { type: 'info', delay: 4000 });

      try {
        const result = await post(endpoints.test, {});
        window.CRM.notify(result.data.message || labels.failed, { type: result.ok ? 'success' : 'error' });
      } catch (error) {
        window.CRM.notify(error.message, { type: 'error' });
      } finally {
        button.disabled = false;
      }
    });

    loadState();
  })();
</script>

<?php
require SystemURLs::getDocumentRoot() . '/Include/Footer.php';
