{**
 * Csomagpiac – beállítások (Modulok > Csomagpiac > Beállítás).
 *}
<div class="csp-admin" id="csp-settings">
  <div id="csp-alert"></div>
  {$update_banner nofilter}

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-truck"></i> Csomagpiac <span class="csp-muted">{$t.text_version|sprintf:$version|escape:'html':'UTF-8'}</span>
      <span class="panel-heading-action">
        <a href="{$urls.shipments|escape:'html':'UTF-8'}" class="btn btn-default btn-sm"><i class="icon-list"></i> {$t.button_shipments|escape:'html':'UTF-8'}</a>
      </span>
    </div>

    <form id="csp-form" class="form-horizontal" action="{$urls.save|escape:'html':'UTF-8'}" method="post" autocomplete="off">
      <ul class="nav nav-tabs" role="tablist">
        <li class="active"><a href="#csp-tab-general" data-toggle="tab">{$t.tab_general|escape:'html':'UTF-8'}</a></li>
        <li><a href="#csp-tab-methods" data-toggle="tab">{$t.tab_methods|escape:'html':'UTF-8'}</a></li>
        <li><a href="#csp-tab-points" data-toggle="tab">{$t.tab_points|escape:'html':'UTF-8'}</a></li>
        <li><a href="#csp-tab-pannonxp" data-toggle="tab">{$t.tab_pannonxp|escape:'html':'UTF-8'}</a></li>
        <li><a href="#csp-tab-packeta" data-toggle="tab">{$t.tab_packeta|escape:'html':'UTF-8'}</a></li>
        <li><a href="#csp-tab-tracking" data-toggle="tab">{$t.tab_tracking|escape:'html':'UTF-8'}</a></li>
        <li><a href="#csp-tab-log" data-toggle="tab">{$t.tab_log|escape:'html':'UTF-8'}</a></li>
      </ul>

      <div class="tab-content csp-tab-content">

        {* ============================================================ Általános *}
        <div id="csp-tab-general" class="tab-pane active">
          <fieldset>
            <legend>{$t.legend_connection|escape:'html':'UTF-8'}</legend>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_status|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <label class="csp-switch"><input type="checkbox" name="csomagpiac[status]" value="1"{if $s.status} checked{/if}> <span>{$t.help_status|escape:'html':'UTF-8'}</span></label>
              </div>
            </div>
            <div class="form-group">
              <label class="control-label col-lg-3" for="csp-input-token">{$t.entry_token|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <input type="password" name="csomagpiac[token]" value="" placeholder="{$token_hint|escape:'html':'UTF-8'}" id="csp-input-token" class="form-control" autocomplete="new-password">
                <p class="help-block">{$t.help_token|escape:'html':'UTF-8'}</p>
              </div>
            </div>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_dev_mode|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <label class="csp-switch"><input type="checkbox" name="csomagpiac[dev_mode]" value="1"{if $s.dev_mode} checked{/if}> <span>{$t.help_dev_mode|escape:'html':'UTF-8'}</span></label>
              </div>
            </div>
            <div class="form-group">
              <div class="col-lg-9 col-lg-offset-3">
                <div id="csp-account" class="alert {if $account.connected && !$account.error}alert-success{elseif $account.error}alert-danger{else}alert-info{/if}">
                  {if $account.connected}
                    <strong>{$t.text_connected|escape:'html':'UTF-8'}</strong> <span class="csp-muted">{$t.text_api_url|sprintf:$account.api_url|escape:'html':'UTF-8'}</span><br>
                    {$t.text_enabled_carriers|escape:'html':'UTF-8'} <strong>{if $account.carriers}{$account.carriers|escape:'html':'UTF-8'}{else}-{/if}</strong><br>
                    {$t.text_sender_locations|escape:'html':'UTF-8'} {$account.locations|intval}<br>
                    <span class="csp-muted">{$t.text_refreshed|sprintf:$account.refreshed|escape:'html':'UTF-8'}</span>
                  {elseif $has_token}
                    <strong>{$t.text_not_connected|escape:'html':'UTF-8'}</strong> <span class="csp-muted">{$t.text_api_url|sprintf:$account.api_url|escape:'html':'UTF-8'}</span>
                  {else}
                    <strong>{$t.text_not_connected|escape:'html':'UTF-8'}</strong> – {$t.text_save_token|escape:'html':'UTF-8'}
                  {/if}
                  {if $account.error}<br>{$t.text_last_error|sprintf:$account.error|escape:'html':'UTF-8'}{/if}
                </div>
                <button type="button" id="csp-button-account" class="btn btn-default"{if !$has_token} disabled{/if}><i class="icon-refresh"></i> {$t.button_test_connection|escape:'html':'UTF-8'}</button>
              </div>
            </div>
          </fieldset>

          <fieldset>
            <legend>{$t.legend_shipping|escape:'html':'UTF-8'}</legend>
            <div class="form-group">
              <label class="control-label col-lg-3" for="csp-input-pickup-loc">{$t.entry_pickup_loc|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <select name="csomagpiac[pickup_loc]" id="csp-input-pickup-loc" class="form-control">
                  <option value="">{$t.text_default_location|escape:'html':'UTF-8'}</option>
                  {foreach $sender_locations as $id => $name}
                    <option value="{$id|escape:'html':'UTF-8'}"{if "`$id`" == "`$s.pickup_loc`"} selected{/if}>{$name|escape:'html':'UTF-8'}</option>
                  {/foreach}
                </select>
                <p class="help-block">{$t.help_pickup_loc|escape:'html':'UTF-8'}</p>
              </div>
            </div>
            <div class="form-group" id="csp-input-default-weight">
              <label class="control-label col-lg-3">{$t.entry_default_weight|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <input type="text" name="csomagpiac[default_weight]" value="{$s.default_weight|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                <p class="csp-error" id="csp-error-default-weight"></p>
                <p class="help-block">{$t.help_default_weight|escape:'html':'UTF-8'}</p>
              </div>
            </div>
            <div class="form-group">
              <label class="control-label col-lg-3" for="csp-input-shop-id">{$t.entry_shop_id|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <input type="text" name="csomagpiac[shop_id]" value="{$s.shop_id|escape:'html':'UTF-8'}" placeholder="{$default_shop_id|escape:'html':'UTF-8'}" id="csp-input-shop-id" class="form-control" maxlength="32">
                <p class="help-block">{$t.help_shop_id|escape:'html':'UTF-8'}</p>
              </div>
            </div>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_disable_observation|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <label class="csp-switch"><input type="checkbox" name="csomagpiac[disable_observation]" value="1"{if $s.disable_observation} checked{/if}> <span>{$t.help_disable_observation|escape:'html':'UTF-8'}</span></label>
              </div>
            </div>
          </fieldset>

          <fieldset>
            <legend>{$t.legend_prices|escape:'html':'UTF-8'}</legend>
            <div class="form-group">
              <label class="control-label col-lg-3" for="csp-input-tax">{$t.entry_tax_class|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <select name="csomagpiac[tax_rules_group]" id="csp-input-tax" class="form-control">
                  <option value="0">{$t.text_none|escape:'html':'UTF-8'}</option>
                  {foreach $tax_groups as $group}
                    <option value="{$group.id_tax_rules_group|intval}"{if $group.id_tax_rules_group == $s.tax_rules_group} selected{/if}>{$group.name|escape:'html':'UTF-8'}</option>
                  {/foreach}
                </select>
                <p class="help-block">{$t.help_tax_class|escape:'html':'UTF-8'}</p>
              </div>
            </div>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_cost_with_tax|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <label class="csp-switch"><input type="checkbox" name="csomagpiac[cost_with_tax]" value="1"{if $s.cost_with_tax} checked{/if}> <span>{$t.help_cost_with_tax|escape:'html':'UTF-8'}</span></label>
              </div>
            </div>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_cod_payments|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                {foreach $payment_modules as $payment}
                  <div class="checkbox">
                    <label><input type="checkbox" name="csomagpiac[cod_payments][]" value="{$payment.code|escape:'html':'UTF-8'}"{if in_array($payment.code, $s.cod_payments)} checked{/if}> {$payment.name|escape:'html':'UTF-8'} <code>{$payment.code|escape:'html':'UTF-8'}</code></label>
                  </div>
                {/foreach}
                <p class="help-block">{$t.help_cod_payments|escape:'html':'UTF-8'}</p>
                <p class="help-block">{$t.text_cod_fee_intro|escape:'html':'UTF-8'}</p>
              </div>
            </div>
          </fieldset>

          <fieldset>
            <legend>{$t.legend_labels|escape:'html':'UTF-8'}</legend>
            <div class="form-group">
              <label class="control-label col-lg-3" for="csp-input-label-format">{$t.entry_label_format|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <select name="csomagpiac[label_format]" id="csp-input-label-format" class="form-control">
                  <option value="a6"{if $s.label_format == 'a6'} selected{/if}>{$t.text_label_a6|escape:'html':'UTF-8'}</option>
                  <option value="a4"{if $s.label_format == 'a4'} selected{/if}>{$t.text_label_a4|escape:'html':'UTF-8'}</option>
                </select>
              </div>
            </div>
            <div class="form-group">
              <label class="control-label col-lg-3" for="csp-input-bulk-layout">{$t.entry_bulk_layout|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <select name="csomagpiac[bulk_layout]" id="csp-input-bulk-layout" class="form-control">
                  <option value="4up"{if $s.bulk_layout == '4up'} selected{/if}>{$t.text_bulk_4up|escape:'html':'UTF-8'}</option>
                  <option value="single"{if $s.bulk_layout == 'single'} selected{/if}>{$t.text_bulk_single|escape:'html':'UTF-8'}</option>
                </select>
              </div>
            </div>
          </fieldset>

          <fieldset>
            <legend>{$t.legend_insurance|escape:'html':'UTF-8'}</legend>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_mpl_insurance|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <label class="csp-switch"><input type="checkbox" name="csomagpiac[mpl_insurance]" value="1"{if $s.mpl_insurance} checked{/if}> <span>{$t.help_mpl_insurance|escape:'html':'UTF-8'}</span></label>
              </div>
            </div>
          </fieldset>

          <fieldset>
            <legend>{$t.legend_updates|escape:'html':'UTF-8'}</legend>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_update_check|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <label class="csp-switch"><input type="checkbox" name="csomagpiac[update_check]" value="1"{if $s.update_check} checked{/if}> <span>{$t.help_update_check|escape:'html':'UTF-8'}</span></label>
              </div>
            </div>
            <div class="form-group">
              <div class="col-lg-9 col-lg-offset-3">
                <div id="csp-update-status" class="alert alert-{$update_status.tone|escape:'html':'UTF-8'}">{$update_status.text|escape:'html':'UTF-8'}</div>
                <button type="button" id="csp-button-update-check" class="btn btn-default"><i class="icon-refresh"></i> {$t.button_update_check|escape:'html':'UTF-8'}</button>
                <a href="{$releases_url|escape:'html':'UTF-8'}" class="btn btn-link" target="_blank" rel="noopener">{$t.text_all_releases|escape:'html':'UTF-8'}</a>
              </div>
            </div>
          </fieldset>

          <fieldset>
            <legend>{$t.legend_uninstall|escape:'html':'UTF-8'}</legend>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_delete_data|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <label class="csp-switch"><input type="checkbox" name="csomagpiac[delete_data]" value="1"{if $s.delete_data} checked{/if}> <span>{$t.help_delete_data|escape:'html':'UTF-8'}</span></label>
              </div>
            </div>
          </fieldset>
        </div>

        {* ============================================================ Szállítási módok *}
        <div id="csp-tab-methods" class="tab-pane">
          <p class="csp-muted">{$t.text_methods_intro|escape:'html':'UTF-8'}</p>
          <div class="panel-group" id="csp-methods">
            {foreach $carriers as $carrier}
              {assign var=m value=$carrier.method}
              {assign var=base value="csomagpiac[methods][`$carrier.key`]"}
              <div class="panel panel-default csp-method" data-csp-method="{$carrier.key|escape:'html':'UTF-8'}">
                <div class="panel-heading csp-method__head" data-toggle="collapse" data-parent="#csp-methods" data-target="#csp-method-{$carrier.id|escape:'html':'UTF-8'}">
                  <span class="label {if $m.status}label-success{else}label-default{/if}" data-csp-badge>{if $m.status}{$t.text_yes|escape:'html':'UTF-8'}{else}{$t.text_no|escape:'html':'UTF-8'}{/if}</span>
                  <strong>{$carrier.label|escape:'html':'UTF-8'}</strong>
                  <span class="csp-muted">{$carrier.kind_text|escape:'html':'UTF-8'}</span>
                  {if $carrier.not_allowed}<span class="label label-warning">{$t.text_not_in_account|escape:'html':'UTF-8'}</span>{/if}
                </div>
                <div id="csp-method-{$carrier.id|escape:'html':'UTF-8'}" class="panel-collapse collapse">
                  <div class="panel-body">
                    {if $carrier.rules}<div class="alert alert-info">{$t.text_rules_info|escape:'html':'UTF-8'}: {$carrier.rules|escape:'html':'UTF-8'}</div>{/if}
                    <p class="csp-muted">{if $carrier.id_carrier}{$carrier.carrier_link nofilter}{else}{$t.text_carrier_missing|escape:'html':'UTF-8'}{/if}</p>
                    <div class="form-group">
                      <label class="control-label col-lg-3">{$t.entry_method_status|escape:'html':'UTF-8'}</label>
                      <div class="col-lg-9">
                        <label class="csp-switch"><input type="checkbox" name="{$base|escape:'html':'UTF-8'}[status]" value="1" data-csp-status{if $m.status} checked{/if}> <span></span></label>
                      </div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-lg-3">{$t.entry_title|escape:'html':'UTF-8'}</label>
                      <div class="col-lg-9"><input type="text" name="{$base|escape:'html':'UTF-8'}[title]" value="{$m.title|escape:'html':'UTF-8'}" class="form-control" maxlength="64"></div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-lg-3">{$t.entry_cost_by|escape:'html':'UTF-8'}</label>
                      <div class="col-lg-9">
                        <select name="{$base|escape:'html':'UTF-8'}[cost_by]" class="form-control" data-csp-cost-by>
                          {foreach $cost_by_options as $value => $name}
                            <option value="{$value|escape:'html':'UTF-8'}"{if $value == $m.cost_by} selected{/if}>{$name|escape:'html':'UTF-8'}</option>
                          {/foreach}
                        </select>
                      </div>
                    </div>
                    <div class="form-group" id="csp-input-{$carrier.id|escape:'html':'UTF-8'}-cost">
                      <label class="control-label col-lg-3">{$t.entry_cost|escape:'html':'UTF-8'}</label>
                      <div class="col-lg-9">
                        <input type="text" name="{$base|escape:'html':'UTF-8'}[cost]" value="{$m.cost|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                        <p class="csp-error" id="csp-error-{$carrier.id|escape:'html':'UTF-8'}-cost"></p>
                      </div>
                    </div>
                    {foreach ['weight_rules', 'total_rules'] as $field}
                      {assign var=fid value=$field|replace:'_':'-'}
                      <div class="form-group" data-csp-rules="{$field|escape:'html':'UTF-8'}" id="csp-input-{$carrier.id|escape:'html':'UTF-8'}-{$fid|escape:'html':'UTF-8'}">
                        <label class="control-label col-lg-3">{if $field == 'weight_rules'}{$t.entry_weight_rules|escape:'html':'UTF-8'}{else}{$t.entry_total_rules|escape:'html':'UTF-8'}{/if}</label>
                        <div class="col-lg-9">
                          <table class="table csp-rules">
                            <thead><tr><th>{$t.text_rule_above|escape:'html':'UTF-8'}</th><th>{$t.text_rule_price|escape:'html':'UTF-8'}</th><th></th></tr></thead>
                            <tbody>
                              {if $field == 'weight_rules'}{assign var=rules value=$m.weight_rules_list}{else}{assign var=rules value=$m.total_rules_list}{/if}
                              {foreach $rules as $rule}
                                <tr>
                                  <td><input type="text" name="{$base|escape:'html':'UTF-8'}[{$field|escape:'html':'UTF-8'}][limit][]" value="{$rule.limit|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal"></td>
                                  <td><input type="text" name="{$base|escape:'html':'UTF-8'}[{$field|escape:'html':'UTF-8'}][price][]" value="{$rule.price|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal"></td>
                                  <td class="text-right"><button type="button" class="btn btn-default" data-csp-remove-rule><i class="icon-minus-sign"></i></button></td>
                                </tr>
                              {/foreach}
                            </tbody>
                          </table>
                          <button type="button" class="btn btn-default btn-sm" data-csp-add-rule data-name="{$base|escape:'html':'UTF-8'}[{$field|escape:'html':'UTF-8'}]"><i class="icon-plus-sign"></i> {$t.text_add_rule|escape:'html':'UTF-8'}</button>
                          <p class="csp-error" id="csp-error-{$carrier.id|escape:'html':'UTF-8'}-{$fid|escape:'html':'UTF-8'}"></p>
                        </div>
                      </div>
                    {/foreach}
                    <div class="form-group" id="csp-input-{$carrier.id|escape:'html':'UTF-8'}-free-min">
                      <label class="control-label col-lg-3">{$t.entry_free_min|escape:'html':'UTF-8'}</label>
                      <div class="col-lg-9">
                        <input type="text" name="{$base|escape:'html':'UTF-8'}[free_min]" value="{$m.free_min|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                        <p class="csp-error" id="csp-error-{$carrier.id|escape:'html':'UTF-8'}-free-min"></p>
                        <p class="help-block">{$t.help_free_min|escape:'html':'UTF-8'}</p>
                      </div>
                    </div>
                    <div class="form-group" id="csp-input-{$carrier.id|escape:'html':'UTF-8'}-max-weight">
                      <label class="control-label col-lg-3">{$t.entry_max_weight|escape:'html':'UTF-8'}</label>
                      <div class="col-lg-9">
                        <input type="text" name="{$base|escape:'html':'UTF-8'}[max_weight]" value="{$m.max_weight|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                        <p class="csp-error" id="csp-error-{$carrier.id|escape:'html':'UTF-8'}-max-weight"></p>
                        <p class="help-block">{$t.help_max_weight|escape:'html':'UTF-8'}</p>
                      </div>
                    </div>
                    <div class="form-group" id="csp-input-{$carrier.id|escape:'html':'UTF-8'}-cod-cost">
                      <label class="control-label col-lg-3">{$t.entry_cod_cost|escape:'html':'UTF-8'}</label>
                      <div class="col-lg-9">
                        <input type="text" name="{$base|escape:'html':'UTF-8'}[cod_cost]" value="{$m.cod_cost|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                        <p class="csp-error" id="csp-error-{$carrier.id|escape:'html':'UTF-8'}-cod-cost"></p>
                      </div>
                    </div>
                    {if $carrier.automata}
                      <div class="form-group">
                        <label class="control-label col-lg-3">{$t.entry_automata|escape:'html':'UTF-8'}</label>
                        <div class="col-lg-9">
                          <label class="csp-switch"><input type="checkbox" name="{$base|escape:'html':'UTF-8'}[automata]" value="1"{if $m.automata} checked{/if}> <span>{$t.help_automata|escape:'html':'UTF-8'}</span></label>
                        </div>
                      </div>
                    {/if}
                  </div>
                </div>
              </div>
            {/foreach}
          </div>
        </div>

        {* ============================================================ Csomagpontok és térkép *}
        <div id="csp-tab-points" class="tab-pane">
          <fieldset>
            <legend>{$t.tab_points|escape:'html':'UTF-8'}</legend>
            <p class="csp-muted">{$t.text_points_intro|escape:'html':'UTF-8'}</p>
            <table class="table csp-table-auto">
              <thead><tr><th>{$t.column_carrier|escape:'html':'UTF-8'}</th><th class="text-right">{$t.column_points|escape:'html':'UTF-8'}</th></tr></thead>
              <tbody>
                {foreach $points.rows as $row}
                  <tr><td>{$row.label|escape:'html':'UTF-8'}</td><td class="text-right">{$row.count|intval}</td></tr>
                {/foreach}
              </tbody>
            </table>
            <p>{if $points.total}{$t.text_points_total|sprintf:$points.total|escape:'html':'UTF-8'}{else}{$t.text_points_none|escape:'html':'UTF-8'}{/if} · {$t.text_points_last|sprintf:$points.synced_at|escape:'html':'UTF-8'}</p>
            {if $points.error}<div class="alert alert-danger">{$t.text_last_error|sprintf:$points.error|escape:'html':'UTF-8'}</div>{/if}
            <div class="progress csp-hidden" id="csp-points-progress"><div class="progress-bar progress-bar-striped active" role="progressbar" style="width: 0%">0%</div></div>
            <button type="button" id="csp-button-points" class="btn btn-default"{if !$has_token} disabled{/if}><i class="icon-refresh"></i> {$t.button_sync_points|escape:'html':'UTF-8'}</button>
          </fieldset>
          <fieldset>
            <legend>{$t.legend_map|escape:'html':'UTF-8'}</legend>
            <p class="csp-muted">{$t.text_map_intro|escape:'html':'UTF-8'}</p>
            <div class="form-group" id="csp-input-map-tile-url">
              <label class="control-label col-lg-3">{$t.entry_tile_url|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <input type="text" name="csomagpiac[map_tile_url]" value="{$s.map_tile_url|escape:'html':'UTF-8'}" class="form-control">
                <p class="csp-error" id="csp-error-map-tile-url"></p>
              </div>
            </div>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_tile_attribution|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <input type="text" name="csomagpiac[map_tile_attribution]" value="{$s.map_tile_attribution|escape:'html':'UTF-8'}" class="form-control">
                <p class="help-block">{$t.help_tile_attribution|escape:'html':'UTF-8'}</p>
              </div>
            </div>
          </fieldset>
        </div>

        {* ============================================================ Pannon XP *}
        <div id="csp-tab-pannonxp" class="tab-pane">
          <p class="csp-muted">{$t.text_pxp_intro|escape:'html':'UTF-8'}</p>
          {foreach ['pxp_category_id' => $t.entry_pxp_category, 'pxp_box_length' => $t.entry_pxp_box_length, 'pxp_box_width' => $t.entry_pxp_box_width, 'pxp_box_height' => $t.entry_pxp_box_height, 'pxp_min_weight' => $t.entry_pxp_min_weight] as $field => $label}
            {assign var=fid value=$field|replace:'_':'-'}
            <div class="form-group" id="csp-input-{$fid|escape:'html':'UTF-8'}">
              <label class="control-label col-lg-3">{$label|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <input type="text" name="csomagpiac[{$field|escape:'html':'UTF-8'}]" value="{$s[$field]|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                <p class="csp-error" id="csp-error-{$fid|escape:'html':'UTF-8'}"></p>
                {if $field == 'pxp_min_weight'}<p class="help-block">{$t.help_pxp_min_weight|escape:'html':'UTF-8'}</p>{/if}
              </div>
            </div>
          {/foreach}
          <div class="form-group">
            <label class="control-label col-lg-3">{$t.entry_pxp_sms|escape:'html':'UTF-8'}</label>
            <div class="col-lg-9">
              <label class="csp-switch"><input type="checkbox" name="csomagpiac[pxp_sms_notification]" value="1"{if $s.pxp_sms_notification} checked{/if}> <span>{$t.help_pxp_sms|escape:'html':'UTF-8'}</span></label>
            </div>
          </div>
          <div class="form-group">
            <label class="control-label col-lg-3">{$t.entry_pxp_insurance|escape:'html':'UTF-8'}</label>
            <div class="col-lg-9">
              <label class="csp-switch"><input type="checkbox" name="csomagpiac[pxp_insurance]" value="1"{if $s.pxp_insurance} checked{/if}> <span>{$t.help_pxp_insurance|escape:'html':'UTF-8'}</span></label>
            </div>
          </div>
        </div>

        {* ============================================================ Packeta *}
        <div id="csp-tab-packeta" class="tab-pane">
          <p class="csp-muted">{$t.text_packeta_intro|escape:'html':'UTF-8'}</p>
          {if !$packeta_known}<div class="alert alert-warning">{$t.text_packeta_unknown|escape:'html':'UTF-8'}</div>{/if}
          {if $packeta_cod_blocked}<div class="alert alert-info">{$t.text_packeta_cod_blocked|sprintf:$packeta_cod_blocked|escape:'html':'UTF-8'}</div>{/if}
          <div class="form-group">
            <label class="control-label col-lg-3">{$t.text_packeta_countries|escape:'html':'UTF-8'}</label>
            <div class="col-lg-9">
              <div class="csp-inline-checks">
                {foreach $packeta_countries as $country}
                  <label class="checkbox-inline"><input type="checkbox" name="csomagpiac[packeta_point_countries][]" value="{$country|escape:'html':'UTF-8'}"{if in_array($country, $s.packeta_point_countries)} checked{/if}> {$country|escape:'html':'UTF-8'}</label>
                {/foreach}
              </div>
              <p class="help-block">{$t.text_packeta_countries_help|escape:'html':'UTF-8'}</p>
            </div>
          </div>
          <div class="form-group" id="csp-input-packeta-size-length">
            <label class="control-label col-lg-3">{$t.entry_packeta_size|escape:'html':'UTF-8'}</label>
            <div class="col-lg-9">
              <div class="input-group csp-size">
                <input type="text" name="csomagpiac[packeta_size_length]" value="{$s.packeta_size_length|escape:'html':'UTF-8'}" placeholder="{$t.entry_length|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                <span class="input-group-addon">×</span>
                <input type="text" name="csomagpiac[packeta_size_width]" value="{$s.packeta_size_width|escape:'html':'UTF-8'}" placeholder="{$t.entry_width|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                <span class="input-group-addon">×</span>
                <input type="text" name="csomagpiac[packeta_size_height]" value="{$s.packeta_size_height|escape:'html':'UTF-8'}" placeholder="{$t.entry_height|escape:'html':'UTF-8'}" class="form-control" inputmode="decimal">
                <span class="input-group-addon">cm</span>
              </div>
              <p class="csp-error" id="csp-error-packeta-size-length"></p>
              <p class="help-block">{$t.help_packeta_size|escape:'html':'UTF-8'}</p>
            </div>
          </div>
        </div>

        {* ============================================================ Követés és státuszok *}
        <div id="csp-tab-tracking" class="tab-pane">
          <fieldset>
            <legend>{$t.legend_tracking|escape:'html':'UTF-8'}</legend>
            <p class="csp-muted">{$t.text_tracking_intro|escape:'html':'UTF-8'}</p>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_tracking_history|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <label class="csp-switch"><input type="checkbox" name="csomagpiac[tracking_history]" value="1"{if $s.tracking_history} checked{/if}> <span>{$t.help_tracking_history|escape:'html':'UTF-8'}</span></label>
              </div>
            </div>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_tracking_notify|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <label class="csp-switch"><input type="checkbox" name="csomagpiac[tracking_notify]" value="1"{if $s.tracking_notify} checked{/if}> <span>{$t.help_tracking_notify|escape:'html':'UTF-8'}</span></label>
              </div>
            </div>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_tracking_text|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <textarea name="csomagpiac[tracking_text]" rows="3" class="form-control">{$s.tracking_text|escape:'html':'UTF-8'}</textarea>
                <p class="help-block">{$t.help_tracking_text|escape:'html':'UTF-8'}</p>
              </div>
            </div>
          </fieldset>
          <fieldset>
            <legend>{$t.legend_status_sync|escape:'html':'UTF-8'}</legend>
            <p class="csp-muted">{$t.text_status_intro|escape:'html':'UTF-8'}</p>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_status_sync|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <select name="csomagpiac[status_sync]" class="form-control">
                  <option value="disabled"{if $s.status_sync == 'disabled'} selected{/if}>{$t.text_sync_disabled|escape:'html':'UTF-8'}</option>
                  <option value="once_per_day"{if $s.status_sync == 'once_per_day'} selected{/if}>{$t.text_sync_daily|escape:'html':'UTF-8'}</option>
                  <option value="twice_per_day"{if $s.status_sync == 'twice_per_day'} selected{/if}>{$t.text_sync_twice|escape:'html':'UTF-8'}</option>
                  <option value="hourly"{if $s.status_sync == 'hourly'} selected{/if}>{$t.text_sync_hourly|escape:'html':'UTF-8'}</option>
                </select>
                <p class="help-block">{$t.text_status_last|sprintf:$status_last_run|escape:'html':'UTF-8'}</p>
              </div>
            </div>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_status_excluded|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <div class="csp-scroll-box">
                  {foreach $order_states as $state}
                    <div class="checkbox"><label><input type="checkbox" name="csomagpiac[status_sync_excluded][]" value="{$state.id_order_state|intval}"{if in_array($state.id_order_state, $s.status_sync_excluded)} checked{/if}> {$state.name|escape:'html':'UTF-8'}</label></div>
                  {/foreach}
                </div>
                <p class="help-block">{$t.help_status_excluded|escape:'html':'UTF-8'}</p>
              </div>
            </div>
            <div class="form-group">
              <div class="col-lg-9 col-lg-offset-3">
                <button type="button" id="csp-button-status" class="btn btn-default"{if !$has_token} disabled{/if}><i class="icon-refresh"></i> {$t.button_sync_status|escape:'html':'UTF-8'}</button>
              </div>
            </div>
          </fieldset>
          <fieldset>
            <legend>{$t.legend_status_mapping|escape:'html':'UTF-8'}</legend>
            <table class="table csp-table-auto">
              <thead><tr><th>{$t.column_shipment_status|escape:'html':'UTF-8'}</th><th>{$t.column_order_status|escape:'html':'UTF-8'}</th></tr></thead>
              <tbody>
                {foreach $shipment_statuses as $status_id => $label}
                  <tr>
                    <td>{$label|escape:'html':'UTF-8'}</td>
                    <td>
                      <select name="csomagpiac[status_mapping][{$status_id|intval}]" class="form-control">
                        <option value="0">{$t.text_no_change|escape:'html':'UTF-8'}</option>
                        {foreach $order_states as $state}
                          <option value="{$state.id_order_state|intval}"{if isset($status_mapping[$status_id]) && $status_mapping[$status_id] == $state.id_order_state} selected{/if}>{$state.name|escape:'html':'UTF-8'}</option>
                        {/foreach}
                      </select>
                    </td>
                  </tr>
                {/foreach}
              </tbody>
            </table>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.entry_status_mapping_notify|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9">
                <label class="csp-switch"><input type="checkbox" name="csomagpiac[status_mapping_notify]" value="1"{if $s.status_mapping_notify} checked{/if}> <span>{$t.help_status_mapping_notify|escape:'html':'UTF-8'}</span></label>
              </div>
            </div>
          </fieldset>
          <fieldset>
            <legend>{$t.legend_cron|escape:'html':'UTF-8'}</legend>
            <p>{$cron_text nofilter}</p>
            <div class="form-group">
              <label class="control-label col-lg-3">{$t.text_cron_url|escape:'html':'UTF-8'}</label>
              <div class="col-lg-9"><input type="text" readonly value="{$cron_url|escape:'html':'UTF-8'}" class="form-control csp-mono" onclick="this.select();"></div>
            </div>
          </fieldset>
        </div>

        {* ============================================================ Napló *}
        <div id="csp-tab-log" class="tab-pane">
          <p class="csp-muted">{$t.text_log_intro|escape:'html':'UTF-8'}</p>
          <div class="form-group">
            <label class="control-label col-lg-3">{$t.entry_debug_log|escape:'html':'UTF-8'}</label>
            <div class="col-lg-9">
              <label class="csp-switch"><input type="checkbox" name="csomagpiac[debug_log]" value="1"{if $s.debug_log} checked{/if}> <span>{$t.help_debug_log|escape:'html':'UTF-8'}</span></label>
            </div>
          </div>
          <div class="csp-toolbar">
            <a href="{$urls.logDownload|escape:'html':'UTF-8'}" class="btn btn-default btn-sm"><i class="icon-download"></i> {$t.button_log_download|escape:'html':'UTF-8'}</a>
            <button type="button" id="csp-button-log-refresh" class="btn btn-default btn-sm"><i class="icon-refresh"></i> {$t.button_log_refresh|escape:'html':'UTF-8'}</button>
            <button type="button" id="csp-button-log-clear" class="btn btn-default btn-sm"><i class="icon-trash"></i> {$t.button_log_clear|escape:'html':'UTF-8'}</button>
            <span class="csp-muted" id="csp-log-count">{$t.text_log_count|sprintf:$log_count|escape:'html':'UTF-8'}</span>
          </div>
          <div class="csp-log-wrap">
            <table class="table table-striped csp-log">
              <thead><tr><th style="width: 160px;">{$t.column_date|escape:'html':'UTF-8'}</th><th style="width: 80px;">{$t.column_level|escape:'html':'UTF-8'}</th><th>{$t.column_message|escape:'html':'UTF-8'}</th></tr></thead>
              <tbody id="csp-log-rows">
                {foreach $log as $row}
                  <tr>
                    <td class="csp-nowrap">{$row.date|escape:'html':'UTF-8'}</td>
                    <td><span class="label {if $row.level == 'error'}label-danger{elseif $row.level == 'warning'}label-warning{elseif $row.level == 'debug'}label-default{else}label-info{/if}">{$row.level|escape:'html':'UTF-8'}</span></td>
                    <td>{$row.message|escape:'html':'UTF-8'}{if $row.context}<details><summary class="csp-muted">context</summary><pre>{$row.context|escape:'html':'UTF-8'}</pre></details>{/if}</td>
                  </tr>
                {foreachelse}
                  <tr><td colspan="3" class="text-center csp-muted">{$t.text_log_empty|escape:'html':'UTF-8'}</td></tr>
                {/foreach}
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="panel-footer">
        <button type="submit" class="btn btn-default pull-right" id="csp-button-save"><i class="process-icon-save"></i> {$t.button_save|escape:'html':'UTF-8'}</button>
      </div>
    </form>
  </div>
</div>

<script>
  window.cspSettings = {
    urls: {$urls|json_encode nofilter},
    text: {
      yes: {$t.text_yes|json_encode nofilter},
      no: {$t.text_no|json_encode nofilter},
      confirmClear: {$t.text_confirm_clear|json_encode nofilter},
      empty: {$t.text_log_empty|json_encode nofilter},
      count: {$t.text_log_count|json_encode nofilter}
    }
  };
</script>
<script src="{$module_dir|escape:'html':'UTF-8'}views/js/admin-settings.js?v={$version|escape:'html':'UTF-8'}"></script>
