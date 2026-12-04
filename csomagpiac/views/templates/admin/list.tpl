{**
 * Csomagpiac – Csomagpiac szállítású rendelések (Rendelések > Csomagpiac küldemények).
 *}
{assign var=t value=$csp.t}
<div class="csp-admin" id="csp-list">
  <div id="csp-alert"></div>
  {if !$csp.has_token}<div class="alert alert-warning">{$csp.no_token_html nofilter}</div>{/if}
  {if $csp.dev_mode}<div class="alert alert-info">{$t.text_demo|escape:'html':'UTF-8'}</div>{/if}
  {$csp.update_banner nofilter}

  <div class="panel">
    <div class="panel-heading"><i class="icon-filter"></i> {$t.text_filter|escape:'html':'UTF-8'}</div>
    <form method="get" action="index.php" class="form-inline csp-filter">
      <input type="hidden" name="controller" value="AdminCsomagpiac">
      <input type="hidden" name="token" value="{$csp.token|escape:'html':'UTF-8'}">
      <div class="form-group">
        <label for="csp-f-order">{$t.entry_order_id|escape:'html':'UTF-8'}</label><br>
        <input type="text" name="filter_order_id" id="csp-f-order" value="{$csp.filter.order_id|escape:'html':'UTF-8'}" class="form-control">
      </div>
      <div class="form-group">
        <label for="csp-f-customer">{$t.entry_customer|escape:'html':'UTF-8'}</label><br>
        <input type="text" name="filter_customer" id="csp-f-customer" value="{$csp.filter.customer|escape:'html':'UTF-8'}" class="form-control">
      </div>
      <div class="form-group">
        <label for="csp-f-method">{$t.entry_method|escape:'html':'UTF-8'}</label><br>
        <select name="filter_method" id="csp-f-method" class="form-control">
          <option value="">{$t.text_all|escape:'html':'UTF-8'}</option>
          {foreach $csp.methods as $key => $name}
            <option value="{$key|escape:'html':'UTF-8'}"{if $key == $csp.filter.method} selected{/if}>{$name|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
      </div>
      <div class="form-group">
        <label for="csp-f-status">{$t.entry_shipment_status|escape:'html':'UTF-8'}</label><br>
        <select name="filter_status" id="csp-f-status" class="form-control">
          <option value="">{$t.text_all|escape:'html':'UTF-8'}</option>
          {foreach $csp.statuses as $key => $name}
            <option value="{$key|escape:'html':'UTF-8'}"{if $key == $csp.filter.status} selected{/if}>{$name|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
      </div>
      <div class="form-group">
        <br><button type="submit" class="btn btn-default"><i class="icon-search"></i> {$t.button_filter|escape:'html':'UTF-8'}</button>
      </div>
    </form>
  </div>

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-truck"></i> {$t.text_list|escape:'html':'UTF-8'}
      <span class="panel-heading-action">
        <a href="{$csp.settings_url|escape:'html':'UTF-8'}" class="btn btn-default btn-sm"><i class="icon-cogs"></i> {$t.button_settings|escape:'html':'UTF-8'}</a>
      </span>
    </div>
    <div class="csp-toolbar">
      <button type="button" class="btn btn-primary" data-csp-bulk="create"{if !$csp.has_token} disabled{/if}><i class="icon-tags"></i> {$t.button_bulk_label|escape:'html':'UTF-8'}</button>
      <button type="button" class="btn btn-default" data-csp-bulk="dataOnly"{if !$csp.has_token} disabled{/if}><i class="icon-upload"></i> {$t.button_bulk_data|escape:'html':'UTF-8'}</button>
      <button type="button" class="btn btn-success" data-csp-bulk="print"><i class="icon-print"></i> {$t.button_bulk_print|escape:'html':'UTF-8'}</button>
      <button type="button" class="btn btn-default" data-csp-bulk="refresh"{if !$csp.has_token} disabled{/if}><i class="icon-refresh"></i> {$t.button_bulk_refresh|escape:'html':'UTF-8'}</button>
    </div>
    <div class="progress csp-hidden" id="csp-bulk-progress"><div class="progress-bar progress-bar-striped active" role="progressbar" style="width: 0%"></div></div>
    <div id="csp-bulk-log" class="csp-bulk-log"></div>

    <div class="table-responsive">
      <table class="table table-hover" id="csp-orders">
        <thead>
          <tr>
            <th class="text-center" style="width: 1px;"><input type="checkbox" id="csp-select-all"></th>
            <th>{$t.column_order_id|escape:'html':'UTF-8'}</th>
            <th>{$t.column_customer|escape:'html':'UTF-8'}</th>
            <th>{$t.column_method|escape:'html':'UTF-8'}</th>
            <th>{$t.column_shipment|escape:'html':'UTF-8'}</th>
            <th>{$t.column_order_status|escape:'html':'UTF-8'}</th>
            <th class="text-right">{$t.column_total|escape:'html':'UTF-8'}</th>
            <th>{$t.column_date|escape:'html':'UTF-8'}</th>
            <th class="text-right">{$t.column_action|escape:'html':'UTF-8'}</th>
          </tr>
        </thead>
        <tbody>
          {foreach $csp.orders as $order}
            <tr data-order-id="{$order.order_id|intval}">
              <td class="text-center"><input type="checkbox" name="selected[]" value="{$order.order_id|intval}"></td>
              <td><a href="{$order.href|escape:'html':'UTF-8'}">#{$order.order_id|intval}</a><br><span class="csp-muted">{$order.reference|escape:'html':'UTF-8'}</span></td>
              <td>{$order.customer|escape:'html':'UTF-8'}<br><span class="csp-muted">{$order.address|escape:'html':'UTF-8'}</span></td>
              <td>{$order.method|escape:'html':'UTF-8'}{if $order.cod} <span class="label label-warning">{$t.text_cod|escape:'html':'UTF-8'}</span>{/if}{if $order.point}<br><span class="csp-muted">{$order.point|escape:'html':'UTF-8'}</span>{/if}</td>
              <td>
                <span class="csp-status csp-status--{$order.tone|escape:'html':'UTF-8'}">{$order.status|escape:'html':'UTF-8'}</span>
                {if $order.identifier}<br>{if $order.tracking}<a href="{$order.tracking|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{$order.identifier|escape:'html':'UTF-8'}</a>{else}{$order.identifier|escape:'html':'UTF-8'}{/if}{/if}
                {if $order.error}<br><span class="csp-error-text" title="{$order.error_full|escape:'html':'UTF-8'}">{$order.error|escape:'html':'UTF-8'}</span>{/if}
              </td>
              <td><span class="label" style="background-color: {$order.state_color|escape:'html':'UTF-8'};">{$order.order_state|escape:'html':'UTF-8'}</span></td>
              <td class="text-right">{$order.total|escape:'html':'UTF-8'}</td>
              <td class="csp-nowrap">{$order.date|escape:'html':'UTF-8'}</td>
              <td class="text-right csp-nowrap">
                {if $order.label}<a href="{$order.label|escape:'html':'UTF-8'}" target="_blank" class="btn btn-success btn-sm" title="{$t.button_label|escape:'html':'UTF-8'}"><i class="icon-file-text"></i></a>{/if}
                <a href="{$order.href|escape:'html':'UTF-8'}" class="btn btn-default btn-sm" title="{$t.text_view_order|escape:'html':'UTF-8'}"><i class="icon-search"></i></a>
              </td>
            </tr>
          {foreachelse}
            <tr><td class="text-center csp-muted" colspan="9">{$t.text_no_results|escape:'html':'UTF-8'}</td></tr>
          {/foreach}
        </tbody>
      </table>
    </div>
    <div class="row">
      <div class="col-sm-8">
        {if $csp.pages|count > 1}
          <ul class="pagination">
            {foreach $csp.pages as $p}
              {if $p.page}<li{if $p.active} class="active"{/if}><a href="{$p.href|escape:'html':'UTF-8'}">{$p.page|intval}</a></li>{else}<li class="disabled"><span>…</span></li>{/if}
            {/foreach}
          </ul>
        {/if}
      </div>
      <div class="col-sm-4 text-right csp-muted">{$csp.results|escape:'html':'UTF-8'}</div>
    </div>
  </div>
</div>
<script type="application/json" id="csp-list-config">{$csp.js|json_encode nofilter}</script>
<script src="{$csp.module_dir|escape:'html':'UTF-8'}views/js/admin-list.js?v={$csp.version|escape:'html':'UTF-8'}"></script>
