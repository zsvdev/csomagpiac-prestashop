{**
 * Csomagpiac – panel a rendelés oldalán (displayAdminOrderMain).
 *}
{assign var=t value=$csp.t}
<div class="card mt-2 csp-admin csp-order-panel" id="csp-order-panel" data-order-id="{$csp.order_id|intval}">
  <div class="card-header d-flex align-items-center">
    <h3 class="card-header-title mb-0">
      <i class="material-icons">local_shipping</i> {$t.text_panel|escape:'html':'UTF-8'} – {$csp.carrier.label|escape:'html':'UTF-8'}
    </h3>
    <span class="csp-status csp-status--{$csp.tone|escape:'html':'UTF-8'} ml-auto" id="csp-status-badge">{$csp.status|escape:'html':'UTF-8'}</span>
  </div>
  <div class="card-body">
    <div id="csp-panel-alert">{if isset($csp_alert)}{$csp_alert nofilter}{/if}</div>
    {if !$csp.has_token}
      <div class="alert alert-warning">{$csp.no_token_html nofilter}</div>
    {/if}
    {if $csp.last_error}
      <div class="alert alert-danger csp-last-error">{$csp.last_error|escape:'html':'UTF-8'}</div>
    {/if}

    <div class="row">
      <div class="col-lg-6">
        <table class="table table-sm csp-kv mb-3">
          <tbody>
            {if $csp.exists}
              <tr><th>{$t.entry_identifier|escape:'html':'UTF-8'}</th><td><strong>{$csp.identifier|escape:'html':'UTF-8'}</strong>{if $csp.csp_identifier != $csp.identifier} <span class="text-muted small">({$csp.csp_identifier|escape:'html':'UTF-8'})</span>{/if}</td></tr>
              {if $csp.tracking_url}<tr><th>{$t.entry_tracking|escape:'html':'UTF-8'}</th><td><a href="{$csp.tracking_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{$csp.tracking_url|escape:'html':'UTF-8'}</a></td></tr>{/if}
              {if $csp.cost}<tr><th>{$t.entry_cost|escape:'html':'UTF-8'}</th><td>{$csp.cost|escape:'html':'UTF-8'} Ft</td></tr>{/if}
              {if $csp.status_date}<tr><th>{$t.entry_status|escape:'html':'UTF-8'}</th><td>{$csp.status|escape:'html':'UTF-8'} <span class="text-muted small">{$csp.status_date|escape:'html':'UTF-8'}</span></td></tr>{/if}
            {/if}
            <tr><th>{$t.entry_cod|escape:'html':'UTF-8'}</th><td>{$csp.cod_text|escape:'html':'UTF-8'}</td></tr>
          </tbody>
        </table>

        {if $csp.carrier.point}
          <div class="form-group">
            <label class="font-weight-bold">{$t.entry_point|escape:'html':'UTF-8'}</label>
            <div id="csp-point-card"></div>
            {if !$csp.point}<small class="form-text text-danger">{$t.text_no_point|escape:'html':'UTF-8'}</small>{/if}
          </div>
        {/if}

        {if $csp.carrier.rules}
          <div class="alert alert-info small py-2">{$t.text_rules|escape:'html':'UTF-8'}: {$csp.carrier.rules|escape:'html':'UTF-8'}</div>
        {/if}
      </div>

      <div class="col-lg-6">
        {if $csp.editable}
          <form id="csp-order-form" onsubmit="return false;">
            <input type="hidden" name="order_id" value="{$csp.order_id|intval}">
            <div class="form-group">
              <label for="csp-pickup-loc">{$t.entry_pickup_loc|escape:'html':'UTF-8'}</label>
              <select name="pickup_loc" id="csp-pickup-loc" class="custom-select custom-select-sm">
                <option value="">{$csp.pickup_default_text|escape:'html':'UTF-8'}</option>
                {foreach $csp.sender_locations as $id => $name}
                  <option value="{$id|escape:'html':'UTF-8'}"{if "`$id`" == $csp.pickup_loc} selected{/if}>{$name|escape:'html':'UTF-8'}</option>
                {/foreach}
              </select>
            </div>
            <div class="form-group">
              <label for="csp-cod">{$t.entry_cod|escape:'html':'UTF-8'}</label>
              <input type="text" name="cod_override" value="{$csp.cod_override|escape:'html':'UTF-8'}" id="csp-cod" class="form-control form-control-sm" inputmode="numeric" placeholder="{$csp.cod_default|intval}">
              <small class="form-text text-muted">{$csp.cod_help|escape:'html':'UTF-8'}</small>
            </div>
            {if $csp.insurance}
              <div class="form-group">
                <label for="csp-insured">{$t.entry_insured|escape:'html':'UTF-8'}</label>
                <input type="text" name="insured_value" value="{$csp.insured_value|escape:'html':'UTF-8'}" id="csp-insured" class="form-control form-control-sm" inputmode="numeric" placeholder="{$csp.insured_default|intval}">
                <small class="form-text text-muted">{$csp.insured_help|escape:'html':'UTF-8'}</small>
              </div>
            {/if}
            {if $csp.carrier.automata}
              <div class="form-group">
                <label for="csp-automata">{$t.entry_automata|escape:'html':'UTF-8'}</label>
                <select name="automata" id="csp-automata" class="custom-select custom-select-sm">
                  <option value=""{if $csp.automata_value == ''} selected{/if}>{$csp.automata_default_text|escape:'html':'UTF-8'}</option>
                  <option value="1"{if $csp.automata_value == '1'} selected{/if}>{$t.text_yes|escape:'html':'UTF-8'}</option>
                  <option value="0"{if $csp.automata_value == '0'} selected{/if}>{$t.text_no|escape:'html':'UTF-8'}</option>
                </select>
              </div>
            {/if}
            {if !$csp.carrier.large}
              <div class="form-group">
                <label>{$t.entry_packages|escape:'html':'UTF-8'}</label>
                <div id="csp-packages" class="csp-packages" data-max="{$csp.max_packages|intval}">
                  {foreach $csp.packages as $package}
                    <input type="text" name="packages[]" value="{$package.value|escape:'html':'UTF-8'}" placeholder="{$package.placeholder|escape:'html':'UTF-8'}" class="form-control form-control-sm" inputmode="decimal">
                  {/foreach}
                  {if $csp.max_packages > 1}<button type="button" class="btn btn-outline-secondary btn-sm" id="csp-add-package">+ {$t.button_add_package|escape:'html':'UTF-8'}</button>{/if}
                </div>
                <small class="form-text text-muted">{$t.text_packages_help|escape:'html':'UTF-8'}</small>
              </div>
            {/if}
            {if $csp.carrier.packeta}
              <div class="form-group">
                <label>{$t.entry_package_size|escape:'html':'UTF-8'}</label>
                <div class="input-group input-group-sm">
                  <input type="text" name="package_size[length]" value="{$csp.package_size.length|escape:'html':'UTF-8'}" placeholder="{$t.entry_length|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                  <div class="input-group-append input-group-prepend"><span class="input-group-text">×</span></div>
                  <input type="text" name="package_size[width]" value="{$csp.package_size.width|escape:'html':'UTF-8'}" placeholder="{$t.entry_width|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                  <div class="input-group-append input-group-prepend"><span class="input-group-text">×</span></div>
                  <input type="text" name="package_size[height]" value="{$csp.package_size.height|escape:'html':'UTF-8'}" placeholder="{$t.entry_height|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                  <div class="input-group-append"><span class="input-group-text">{$t.text_cm|escape:'html':'UTF-8'}</span></div>
                </div>
                <small class="form-text text-muted">{$csp.size_help|escape:'html':'UTF-8'}{if $csp.package_size_required} <strong class="text-danger">{$t.text_size_required|escape:'html':'UTF-8'}</strong>{/if}</small>
              </div>
            {/if}
            {if $csp.carrier.large}
              <div class="form-group">
                <label>{$t.entry_boxes|escape:'html':'UTF-8'}</label>
                <table class="table table-sm mb-1" id="csp-boxes">
                  <thead><tr><th>{$t.entry_weight|escape:'html':'UTF-8'}</th><th>{$t.entry_length|escape:'html':'UTF-8'}</th><th>{$t.entry_width|escape:'html':'UTF-8'}</th><th>{$t.entry_height|escape:'html':'UTF-8'}</th><th></th></tr></thead>
                  <tbody>
                    {foreach $csp.boxes as $index => $box}
                      <tr>
                        <td><input type="text" name="large_items[{$index|intval}][weight]" value="{$box.weight|escape:'html':'UTF-8'}" class="form-control form-control-sm" inputmode="decimal"></td>
                        <td><input type="text" name="large_items[{$index|intval}][length]" value="{$box.length|escape:'html':'UTF-8'}" class="form-control form-control-sm" inputmode="numeric"></td>
                        <td><input type="text" name="large_items[{$index|intval}][width]" value="{$box.width|escape:'html':'UTF-8'}" class="form-control form-control-sm" inputmode="numeric"></td>
                        <td><input type="text" name="large_items[{$index|intval}][height]" value="{$box.height|escape:'html':'UTF-8'}" class="form-control form-control-sm" inputmode="numeric"></td>
                        <td><button type="button" class="btn btn-outline-danger btn-sm" data-csp-remove-box>−</button></td>
                      </tr>
                    {/foreach}
                  </tbody>
                </table>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="csp-add-box">+ {$t.button_add_box|escape:'html':'UTF-8'}</button>
                <small class="form-text text-muted">{$csp.box_help|escape:'html':'UTF-8'}</small>
              </div>
            {/if}
          </form>
        {elseif $csp.can_finalize}
          <div class="alert alert-info">{$t.text_large_recorded|escape:'html':'UTF-8'}</div>
        {/if}
      </div>
    </div>

    {if $csp.modify}
      <div class="csp-actions">
        {if $csp.editable}
          <button type="button" class="btn btn-outline-primary btn-sm" data-csp-action="save">{$t.button_save|escape:'html':'UTF-8'}</button>
        {/if}
        {if $csp.can_label && !$csp.can_finalize}
          <button type="button" class="btn btn-primary btn-sm" data-csp-action="create"{if !$csp.has_token} disabled{/if}>{$t.button_create_label|escape:'html':'UTF-8'}</button>
        {/if}
        {if $csp.can_finalize}
          <button type="button" class="btn btn-primary btn-sm" data-csp-action="finalize"{if !$csp.has_token} disabled{/if}>{$t.button_finalize|escape:'html':'UTF-8'}</button>
        {/if}
        {if $csp.can_data_only}
          <button type="button" class="btn btn-outline-primary btn-sm" data-csp-action="dataOnly"{if !$csp.has_token} disabled{/if}>{$t.button_data_only|escape:'html':'UTF-8'}</button>
        {/if}
        {if $csp.has_label}
          <a href="{$csp.urls.label|escape:'html':'UTF-8'}" target="_blank" class="btn btn-success btn-sm">{$t.button_download_label|escape:'html':'UTF-8'}</a>
        {/if}
        {if $csp.exists}
          <button type="button" class="btn btn-outline-secondary btn-sm" data-csp-action="refresh">{$t.button_refresh_status|escape:'html':'UTF-8'}</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" data-csp-action="history">{$t.button_history|escape:'html':'UTF-8'}</button>
        {/if}
        {if $csp.can_delete}
          <button type="button" class="btn btn-outline-danger btn-sm csp-push" data-csp-action="delete">{$t.button_delete|escape:'html':'UTF-8'}</button>
        {/if}
      </div>
    {/if}

    <div id="csp-history" class="csp-history mt-3" hidden></div>

    {if $csp.notes}
      <details class="mt-3">
        <summary class="text-muted">{$t.text_notes|escape:'html':'UTF-8'} ({$csp.notes|count})</summary>
        <ul class="csp-notes">
          {foreach $csp.notes as $note}
            <li><span class="text-muted">{$note.date_added|escape:'html':'UTF-8'}</span> – {$note.note|escape:'html':'UTF-8'}</li>
          {/foreach}
        </ul>
      </details>
    {/if}
  </div>
  <script type="application/json" id="csp-order-config">{$csp.js|json_encode nofilter}</script>
</div>
{if $csp.with_assets}
  <link rel="stylesheet" href="{$csp.module_dir|escape:'html':'UTF-8'}views/css/admin.css?v={$csp.version|escape:'html':'UTF-8'}">
  {if $csp.picker}<link rel="stylesheet" href="{$csp.module_dir|escape:'html':'UTF-8'}views/css/front.css?v={$csp.version|escape:'html':'UTF-8'}">{/if}
  <script src="{$csp.module_dir|escape:'html':'UTF-8'}views/js/picker.js?v={$csp.version|escape:'html':'UTF-8'}" defer></script>
  <script src="{$csp.module_dir|escape:'html':'UTF-8'}views/js/admin-order.js?v={$csp.version|escape:'html':'UTF-8'}" defer></script>
{/if}
