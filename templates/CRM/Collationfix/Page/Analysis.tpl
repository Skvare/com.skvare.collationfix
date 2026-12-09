{* Collation Fix - analysis page: one tab per table group *}
{* Status badge colours, shared by the legend, the tab panels and the Status column. *}
<style>
  .collationfix-analysis .collationfix-badge-blocked {ldelim} background:#fdd; {rdelim}
  .collationfix-analysis .collationfix-badge-legacy {ldelim} background:#ffd; {rdelim}
  .collationfix-analysis .collationfix-badge-collation {ldelim} background:#e3ecff; {rdelim}
  .collationfix-analysis .collationfix-badge-ok {ldelim} background:#dfe; {rdelim}
  .collationfix-analysis .collationfix-badge-out_of_scope {ldelim} background:#e6e6e6; {rdelim}
  .collationfix-analysis .collationfix-badge-warning {ldelim} background:#fde2b8; {rdelim}
  .collationfix-analysis .collationfix-tabs {ldelim} display:flex; flex-wrap:wrap; margin:1em 0 0; padding:0; border-bottom:1px solid #bbb; {rdelim}
  .collationfix-analysis .collationfix-tabs button {ldelim} font:inherit; color:inherit; cursor:pointer; margin:0 4px -1px 0; padding:6px 12px; background:#f0f0f0; border:1px solid #bbb; border-radius:4px 4px 0 0; {rdelim}
  .collationfix-analysis .collationfix-tabs button[aria-selected="true"] {ldelim} background:#fff; border-bottom-color:#fff; font-weight:bold; {rdelim}
  .collationfix-analysis .collationfix-tabs button[disabled] {ldelim} cursor:default; opacity:0.6; {rdelim}
  .collationfix-analysis .collationfix-tab-count {ldelim} display:inline-block; min-width:1.4em; margin-left:0.3em; padding:0 0.4em; border-radius:1em; background:#a00; color:#fff; font-size:0.85em; font-weight:normal; text-align:center; {rdelim}
  .collationfix-analysis .collationfix-tab-count.is-zero {ldelim} background:#4a7d4a; {rdelim}
  .collationfix-analysis .collationfix-tab-db {ldelim} display:block; font-size:0.8em; font-weight:normal; opacity:0.75; {rdelim}
  .collationfix-analysis .collationfix-panel {ldelim} padding:1em; border:1px solid #bbb; border-top:0; background:#fff; {rdelim}
  .collationfix-analysis .collationfix-panel-head {ldelim} display:flex; flex-wrap:wrap; align-items:flex-start; gap:0 1.5em; {rdelim}
  .collationfix-analysis .collationfix-facts {ldelim} width:auto; margin:0 0 1em; {rdelim}
  .collationfix-analysis .collationfix-facts th {ldelim} text-align:left; white-space:nowrap; vertical-align:top; {rdelim}
  .collationfix-analysis .collationfix-facts .crm-tag-item {ldelim} margin:0 0.3em 0.2em 0; {rdelim}
</style>
<div class="crm-block crm-content-block collationfix-analysis">

  <div class="messages status no-popup">
    <p>
      {ts}Server{/ts}: <strong>{$serverVersion|escape}</strong>{if $isMariaDb} ({ts}MariaDB{/ts}){else} ({ts}MySQL{/ts}){/if} &nbsp;|&nbsp;
      {ts}CiviCRM database{/ts}: <strong>{$databaseName|escape}</strong>
      {if $cms.label} &nbsp;|&nbsp; {ts}CMS{/ts}: <strong>{$cms.label|escape}{if $cms.version} {$cms.version|escape}{/if}</strong>{/if}
    </p>
    <div class="collationfix-overview" style="display:flex; flex-wrap:wrap; align-items:flex-start; gap:0 1.5em;">
      {if $serverDetails}
        <table class="report-layout collationfix-server-details" style="width:auto; margin:0.5em 0;">
          <thead>
            <tr>
              <th>{ts}Server variable{/ts}</th><th>{ts}Value{/ts}</th>
              <th>{ts}Server variable{/ts}</th><th>{ts}Value{/ts}</th>
            </tr>
          </thead>
          <tbody>
            {foreach from=$serverDetails key=name item=value name=sd}
              {if $smarty.foreach.sd.iteration % 2 == 1}<tr>{/if}
                <td><code>{$name|escape}</code> {help id=$name file="CRM/Collationfix/Page/Analysis" title=$name database=$databaseName collation=$targetCollation}</td>
                <td>{$value|escape}</td>
              {if $smarty.foreach.sd.iteration % 2 == 0}</tr>{elseif $smarty.foreach.sd.last}<td></td><td></td></tr>{/if}
            {/foreach}
          </tbody>
        </table>
      {/if}

      {* Legend for the Status column; the badges use the same classes as the tables below. *}
      <table class="report-layout collationfix-legend" style="width:auto; max-width:32em; margin:0.5em 0;">
        <thead>
          <tr><th>{ts}Status{/ts}</th><th>{ts}What it means{/ts}</th></tr>
        </thead>
        <tbody>
          <tr>
            <td><span class="crm-tag-item collationfix-badge-legacy">{ts}Legacy utf8{/ts}</span></td>
            <td>{ts}Still on 3-byte utf8, so it cannot store emoji. Converted when selected.{/ts}</td>
          </tr>
          <tr>
            <td><span class="crm-tag-item collationfix-badge-collation">{ts}Other collation{/ts}</span></td>
            <td>{ts}Already utf8mb4, but on another collation than its group's target. Converted to the target collation when selected, so joins between tables match.{/ts}</td>
          </tr>
          <tr>
            <td><span class="crm-tag-item collationfix-badge-ok">{ts}OK{/ts}</span></td>
            <td>{ts}Matches the target collation; nothing to do. Hidden unless you untick "Hide tables that are already utf8mb4".{/ts}</td>
          </tr>
          <tr>
            <td><span class="crm-tag-item collationfix-badge-out_of_scope">{ts}Out of scope{/ts}</span></td>
            <td>{ts}Uses another character set, such as latin1, which this tool does not convert. It cannot store emoji either; convert it separately. Open Details for which parts.{/ts}</td>
          </tr>
          <tr>
            <td><span class="crm-tag-item collationfix-badge-blocked">{ts}Blocked{/ts}</span></td>
            <td>{ts}Cannot be converted safely, so no SQL is generated and it cannot be selected. Open Details for the reason.{/ts}</td>
          </tr>
          <tr>
            <td><span class="crm-tag-item collationfix-badge-warning">{ts}Warning{/ts}</span></td>
            <td>{ts}Shown beside the status when there is something to read under Details first, such as an index that becomes too long, a large table, or a log table to convert with it.{/ts}</td>
          </tr>
          {if $loggingEnabled}
            <tr>
              <td><span class="crm-tag-item">{ts}Log{/ts}</span></td>
              <td>{ts}A detailed-logging table. It is converted before the table it logs.{/ts}</td>
            </tr>
          {/if}
        </tbody>
      </table>
    </div>
    <p>{ts}Dry run by default: nothing on this page modifies the database. Statements are only executed from the conversion screen after explicit confirmation. Selections on every tab are converted together.{/ts}</p>
  </div>

  <div style="margin-bottom:0.5em;">
    <label>
      <input type="checkbox" id="collationfix-filter-ok" checked/>
      {ts}Hide tables that are already utf8mb4{/ts}
    </label>
  </div>

  <form method="post" action="{$convertUrl}" id="collationfix-form">
    <input type="hidden" name="qfKey" value="{$convertQfKey}"/>

    <div class="collationfix-tabs" role="tablist" aria-label="{ts}Table groups{/ts}">
      {foreach from=$sources key=sourceName item=source}
        <button type="button" role="tab" id="collationfix-tab-{$sourceName}" data-source="{$sourceName}"
          aria-controls="collationfix-panel-{$sourceName}" aria-selected="{if $sourceName eq $activeSource}true{else}false{/if}"
          {if $sourceName neq $activeSource}tabindex="-1"{/if}>
          {$source.label|escape}
          {if $source.available}
            <span class="collationfix-tab-count{if !$source.stats.needs_change} is-zero{/if}" title="{ts}Tables that need conversion{/ts}">{$source.stats.needs_change}</span>
          {/if}
          <span class="collationfix-tab-db">{if $source.database}{$source.database|escape}{else}{ts}database unknown{/ts}{/if}</span>
        </button>
      {/foreach}
    </div>

    {foreach from=$sources key=sourceName item=source}
      {assign var=stats value=$source.stats}
      <div class="collationfix-panel" role="tabpanel" id="collationfix-panel-{$sourceName}" aria-labelledby="collationfix-tab-{$sourceName}"
        data-source="{$sourceName}" data-label="{$source.label|escape}" {if $sourceName neq $activeSource}style="display:none;"{/if}>

        <div class="collationfix-panel-head">
          <table class="report-layout collationfix-facts">
            <tbody>
              <tr>
                <th>{ts}Database{/ts}</th>
                <td>
                  {if $source.database}<code>{$source.database|escape}</code>{else}{ts}unknown{/ts}{/if}
                  {if $sourceName neq 'civicrm' and $source.database}
                    ({if $source.separate}{ts}a separate database{/ts}{else}{ts}the CiviCRM database{/ts}{/if})
                  {/if}
                </td>
              </tr>
              <tr>
                <th>{ts}Default character set{/ts}</th>
                <td>
                  {if $source.defaults}
                    <code>{$source.defaults.charset|escape}</code> / <code>{$source.defaults.collation|escape}</code>
                    {if $source.defaults.is_legacy} <span class="crm-tag-item collationfix-badge-legacy">{ts}Legacy utf8{/ts}</span>{/if}
                    {if $sourceName eq 'civicrm'}
                      {help id="character_set_database" file="CRM/Collationfix/Page/Analysis" title=$source.label database=$source.database collation=$source.target_collation}
                    {elseif $sourceName eq 'logging'}
                      {help id="database_default_logging" file="CRM/Collationfix/Page/Analysis" title=$source.label database=$source.database collation=$source.target_collation}
                    {else}
                      {help id="database_default_cms" file="CRM/Collationfix/Page/Analysis" title=$source.label database=$source.database collation=$source.target_collation label=$source.label}
                    {/if}
                  {else}
                    {ts}unknown (the database cannot be read){/ts}
                  {/if}
                </td>
              </tr>
              {if $source.pattern}
                <tr><th>{ts}Tables in this group{/ts}</th><td>{$source.pattern|escape}</td></tr>
              {/if}
              {if $sourceName eq 'logging'}
                <tr>
                  <th>{ts}Detailed logging{/ts}</th>
                  <td>{if $source.available}{ts}enabled{/ts}{else}{ts}disabled{/ts}{/if}{if $source.separate} ({ts}logging database from CIVICRM_LOGGING_DSN{/ts}){/if}</td>
                </tr>
              {/if}
              {if $sourceName eq 'cms'}
                {if $cms.version}
                  <tr><th>{ts}Version{/ts}</th><td>{$cms.label|escape} {$cms.version|escape}</td></tr>
                {/if}
                {if $cms.connection_charset}
                  <tr>
                    <th>{ts}Connection{/ts}</th>
                    <td>
                      <code>{$cms.connection_charset|escape}</code>{if $cms.connection_collation} / <code>{$cms.connection_collation|escape}</code>{/if}
                      {help id="cms_connection" file="CRM/Collationfix/Page/Analysis" title=$source.label label=$source.label setting=$cms.charset_setting}
                    </td>
                  </tr>
                {/if}
              {/if}
              <tr>
                <th>{ts}Target collation{/ts}</th>
                <td>
                  <strong>{$source.target_collation|escape}</strong>
                  <span class="description">&mdash;
                    {if $source.target_origin eq 'cms'}{ts 1=$source.label|escape}same as %1 creates its tables with (setting "Target collation: CMS tables"){/ts}
                    {elseif $source.target_origin eq 'same'}{ts}same as the CiviCRM target collation (setting "Target collation: CMS tables"){/ts}
                    {elseif $source.target_origin eq 'civicrm'}{ts}same as the CiviCRM target collation, because the CMS collation is unknown (setting "Target collation: CMS tables"){/ts}
                    {elseif $sourceName eq 'cms'}{ts}setting "Target collation: CMS tables"{/ts}
                    {else}{ts}setting "Target collation: CiviCRM and logging tables"{/ts}{/if}
                  </span>
                  (<a href="{$settingsUrl}">{ts}change{/ts}</a>)
                  {if $sourceName eq 'cms'}{help id="cms_target_collation" file="CRM/Collationfix/Page/Analysis" title=$source.label label=$source.label}{/if}
                </td>
              </tr>
            </tbody>
          </table>

          {* A CMS whose prefix cannot be read has no tables to count. *}
          {if $source.database and ($source.available or $sourceName eq 'logging')}
            <table class="report-layout collationfix-facts">
              <tbody>
                <tr>
                  <th>{ts}Tables{/ts}</th>
                  <td>{$stats.tables}{if $stats.views} &nbsp;+&nbsp; {ts 1=$stats.views}%1 views (never altered; they follow their tables){/ts}{/if}</td>
                </tr>
                <tr><th>{ts}Size{/ts}</th><td>{$stats.size_formatted|escape}, {ts 1=$stats.row_count}about %1 rows{/ts}</td></tr>
                {if $stats.engines}
                  <tr>
                    <th>{ts}Engines{/ts}</th>
                    <td>{foreach from=$stats.engines key=engine item=count}<span class="crm-tag-item">{$engine|escape}: {$count}</span>{/foreach}</td>
                  </tr>
                {/if}
                {if $stats.collations}
                  <tr>
                    <th>{ts}Table collations{/ts}</th>
                    <td>{foreach from=$stats.collations key=collation item=count}<span class="crm-tag-item">{$collation|escape}: {$count}</span>{/foreach}</td>
                  </tr>
                {/if}
                {if $source.available}
                  <tr>
                    <th>{ts}Status{/ts}</th>
                    <td>
                      {if $stats.statuses.legacy}<span class="crm-tag-item collationfix-badge-legacy">{ts}Legacy utf8{/ts}: {$stats.statuses.legacy}</span>{/if}
                      {if $stats.statuses.collation}<span class="crm-tag-item collationfix-badge-collation">{ts}Other collation{/ts}: {$stats.statuses.collation}</span>{/if}
                      {if $stats.statuses.blocked}<span class="crm-tag-item collationfix-badge-blocked">{ts}Blocked{/ts}: {$stats.statuses.blocked}</span>{/if}
                      {if $stats.statuses.out_of_scope}<span class="crm-tag-item collationfix-badge-out_of_scope">{ts}Out of scope{/ts}: {$stats.statuses.out_of_scope}</span>{/if}
                      <span class="crm-tag-item collationfix-badge-ok">{ts}OK{/ts}: {$stats.statuses.ok}</span>
                      {if $stats.warnings}<span class="crm-tag-item collationfix-badge-warning">{ts}Warning{/ts}: {$stats.warnings}</span>{/if}
                    </td>
                  </tr>
                  <tr>
                    <th>{ts}Need conversion{/ts}</th>
                    <td>
                      {if $stats.needs_change}
                        <strong style="color:#a00;">{ts 1=$stats.needs_change 2=$stats.analyzed}%1 of %2 tables{/ts}</strong>,
                        {ts 1=$stats.columns 2=$stats.change_size|escape}%1 columns, %2 of data and indexes{/ts}
                      {else}
                        {ts 1=$stats.analyzed}None of %1 tables{/ts}
                      {/if}
                    </td>
                  </tr>
                {/if}
              </tbody>
            </table>
          {/if}
        </div>

        {if $source.notice}
          <div class="messages status no-popup"><p>{$source.notice|escape}</p></div>
        {/if}

        {if $source.errors}
          <div class="messages error no-popup">
            {foreach from=$source.errors item=error}
              <p>{$error|escape}</p>
            {/foreach}
          </div>
        {/if}

        {if $source.warnings}
          <div class="messages warning no-popup">
            {foreach from=$source.warnings item=warning}
              <p>{$warning|escape}</p>
            {/foreach}
          </div>
        {/if}

        {if $source.notices}
          <div class="messages status no-popup">
            {foreach from=$source.notices item=notice}
              <p>{$notice|escape}</p>
            {/foreach}
          </div>
        {/if}

        {if $sourceName eq 'logging' and $stats.needs_change}
          <div class="messages warning no-popup">
            <p>{ts 1=$stats.needs_change}%1 detailed-logging tables need conversion. Convert each one together with the table it logs, on the CiviCRM tab: logging triggers copy every saved value into the log table, so 4-byte characters are rejected there while it is still on utf8. Log tables are converted first. While a log table's ALTER runs, saves to the table it logs wait for it to finish; log tables are often the largest tables, so consider converting them from the command line.{/ts}</p>
          </div>
        {/if}

        {if $sourceName eq 'cms' and $source.available and $stats.needs_change}
          <div class="messages status no-popup">
            <p>{ts 1=$source.label|escape}%1 tables are not selected until you select them: they belong to %1, not CiviCRM. Back up the %1 tables before converting them.{/ts}</p>
          </div>
        {/if}

        {if $source.uncovered}
          <div class="messages warning no-popup">
            <p>{ts 1=$source.uncovered|@count 2=$source.label|escape}%1 %2 tables outside this tool's scope still use 3-byte utf8. They are not listed below and are not converted; convert them separately.{/ts}</p>
            <details>
              <summary>{ts}Show tables{/ts}</summary>
              <ul>
                {foreach from=$source.uncovered key=table item=info}
                  <li><code>{$table|escape}</code> ({$info.engine|escape}, {$info.collation|escape}): {$info.reason|escape}</li>
                {/foreach}
              </ul>
            </details>
          </div>
        {/if}

        {if $source.unassigned}
          <div class="messages status no-popup">
            <p>{ts 1=$source.unassigned|@count 2=$source.database|escape}%1 other tables in the database %2 belong to no group, such as tables of CiviCRM extensions that use another prefix. They are not listed below and are not converted.{/ts}</p>
            <details>
              <summary>{ts}Show tables{/ts}</summary>
              <ul>
                {foreach from=$source.unassigned key=table item=info}
                  <li><code>{$table|escape}</code> ({$info.engine|escape}, {$info.collation|escape}, {$info.size_formatted|escape}){if $info.is_legacy} <span class="crm-tag-item collationfix-badge-legacy">{ts}Legacy utf8{/ts}</span>{/if}</li>
                {/foreach}
              </ul>
            </details>
          </div>
        {/if}

        {if $source.tables}
          <table class="display collationfix-table">
            <thead>
              <tr>
                <th><input type="checkbox" class="collationfix-select-all" title="{ts}Select all on this tab{/ts}" {if $source.checked}checked{/if}/></th>
                <th>{ts}Table{/ts}</th>
                <th>{ts}Current collation{/ts}</th>
                <th>{ts}Target collation{/ts}</th>
                <th>{ts}Columns{/ts}</th>
                <th>{ts}Size{/ts}</th>
                <th>{ts}Status{/ts}</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              {foreach from=$source.tables key=table item=item}
                <tr class="collationfix-row {if $item.status eq 'ok'}collationfix-ok{/if} {cycle values='odd-row,even-row'}">
                  <td>
                    {if $item.needs_change and !$item.blocked}
                      <input type="checkbox" name="tables[]" value="{$table|escape}" class="collationfix-check" {if $source.checked}checked{/if}/>
                    {/if}
                  </td>
                  <td><code>{$table|escape}</code>{if $item.is_log} <span class="crm-tag-item">{ts}Log{/ts}</span>{/if}</td>
                  <td>{$item.current_collation|escape}</td>
                  <td>{if $item.needs_change}{$item.target_collation|escape}{else}-{/if}</td>
                  <td>{$item.columns|@count}</td>
                  <td>{$item.size_formatted|escape}</td>
                  <td>
                    <span class="crm-tag-item collationfix-badge-{$item.status}">{if $item.status eq 'blocked'}{ts}Blocked{/ts}{elseif $item.status eq 'legacy'}{ts}Legacy utf8{/ts}{elseif $item.status eq 'collation'}{ts}Other collation{/ts}{elseif $item.status eq 'out_of_scope'}{ts}Out of scope{/ts}{else}{ts}OK{/ts}{/if}</span>
                    {if $item.warnings}
                      <span class="crm-tag-item collationfix-badge-warning">{ts}Warning{/ts}</span>
                    {/if}
                  </td>
                  <td>
                    {if $item.needs_change or $item.other_charsets}
                      <a href="#" class="collationfix-toggle" data-target="collationfix-detail-{$table|escape}">{ts}Details{/ts}</a>
                    {/if}
                  </td>
                </tr>
                {if $item.needs_change or $item.other_charsets}
                  <tr id="collationfix-detail-{$table|escape}" class="collationfix-detail" style="display:none;">
                    <td></td>
                    <td colspan="7">
                      {if $item.errors}
                        <div class="messages error no-popup">
                          {foreach from=$item.errors item=error}
                            <p>{$error|escape}</p>
                          {/foreach}
                        </div>
                      {/if}
                      {if $item.warnings}
                        <div class="messages warning no-popup">
                          {foreach from=$item.warnings item=warning}
                            <p>{$warning|escape}</p>
                          {/foreach}
                        </div>
                      {/if}
                      {if !$item.needs_change and $item.other_charsets}
                        <div class="messages status no-popup">
                          <p>{ts}Not converted, because they use a character set other than UTF-8. They cannot store 4-byte characters; convert them separately{/ts}:
                          {foreach from=$item.other_charsets item=part name=charsetloop}
                            <code>{$part|escape}</code>{if !$smarty.foreach.charsetloop.last}, {/if}
                          {/foreach}
                          </p>
                        </div>
                      {/if}
                      {if $item.skipped_columns}
                        <div class="messages status no-popup">
                          <p>{ts}Skipped columns{/ts}:
                          {foreach from=$item.skipped_columns item=skip name=skiploop}
                            <code>{$skip.field|escape}</code> ({$skip.reason|escape}){if !$smarty.foreach.skiploop.last}, {/if}
                          {/foreach}
                          </p>
                        </div>
                      {/if}
                      {if $item.needs_change}
                      <table class="form-layout-compressed">
                        <thead>
                          <tr><th>{ts}Column{/ts}</th><th>{ts}Type{/ts}</th><th>{ts}Current{/ts}</th><th>{ts}Target{/ts}</th></tr>
                        </thead>
                        <tbody>
                          {foreach from=$item.columns item=col}
                            <tr>
                              <td><code>{$col.field|escape}</code></td>
                              <td>{$col.type|escape}</td>
                              <td>{$col.current_collation|escape}</td>
                              <td>{$col.target_collation|escape}</td>
                            </tr>
                          {/foreach}
                        </tbody>
                      </table>
                      <strong>{ts}Generated statement{/ts}:</strong>
                      <pre class="collationfix-sql" style="white-space:pre-wrap; background:#f6f6f6; padding:8px; border:1px solid #ddd;">{$item.alter|escape}</pre>
                      {/if}
                    </td>
                  </tr>
                {/if}
              {/foreach}
            </tbody>
          </table>
        {elseif $source.available}
          <div class="messages status no-popup"><p>{ts}No tables to analyze in this group.{/ts}</p></div>
        {/if}
      </div>
    {/foreach}

    <p id="collationfix-selection" class="description" aria-live="polite" style="margin-top:1em;"></p>
    <div class="crm-submit-buttons">
      <button type="submit" class="crm-button" {if !$totalNeedsChange}disabled{/if}>
        <i class="crm-i fa-play" aria-hidden="true"></i> {ts}Review and convert selected tables{/ts}
      </button>
      <button type="submit" class="crm-button" id="collationfix-download" formaction="{$downloadUrl}" {if !$totalNeedsChange}disabled{/if}>
        <i class="crm-i fa-download" aria-hidden="true"></i> {ts}Download selected as .sql{/ts}
      </button>
      <a class="button" href="{$logUrl}"><span><i class="crm-i fa-list" aria-hidden="true"></i> {ts}View conversion log{/ts}</span></a>
    </div>
  </form>

</div>

{literal}
<script type="text/javascript">
  CRM.$(function($) {
    var $tabs = $('.collationfix-analysis [role="tab"]');
    var $panels = $('.collationfix-panel');

    // Show one group's panel. The selection on hidden tabs is kept and
    // submitted with the rest.
    function activate(name, remember) {
      $tabs.each(function() {
        var on = $(this).data('source') === name;
        $(this).attr({'aria-selected': on ? 'true' : 'false', tabindex: on ? 0 : -1});
      });
      $panels.each(function() {
        $(this).toggle($(this).data('source') === name);
      });
      // Keep the tab on reload, without adding a history entry.
      if (remember && window.history && history.replaceState && window.URL) {
        var url = new URL(window.location.href);
        url.searchParams.set('source', name);
        history.replaceState(history.state, '', url.toString());
      }
    }
    $tabs.on('click', function() {
      activate($(this).data('source'), true);
    });
    $tabs.on('keydown', function(e) {
      var index = $tabs.index(this), next = null;
      if (e.key === 'ArrowRight') { next = (index + 1) % $tabs.length; }
      else if (e.key === 'ArrowLeft') { next = (index - 1 + $tabs.length) % $tabs.length; }
      if (next !== null) {
        e.preventDefault();
        $tabs.eq(next).trigger('focus').trigger('click');
      }
    });

    function applyFilter() {
      var hide = $('#collationfix-filter-ok').is(':checked');
      $('.collationfix-row.collationfix-ok').toggle(!hide);
    }
    $('#collationfix-filter-ok').on('change', applyFilter);
    applyFilter();

    // Selected tables per tab, and the select-all box of each tab.
    function updateSelection() {
      var parts = [];
      $panels.each(function() {
        var $checks = $(this).find('.collationfix-check');
        var selected = $checks.filter(':checked').length;
        $(this).find('.collationfix-select-all').prop('checked', $checks.length > 0 && selected === $checks.length);
        if ($checks.length) {
          parts.push($(this).data('label') + ': ' + selected + ' / ' + $checks.length);
        }
      });
      $('#collationfix-selection').text(parts.length ? ts('Selected tables') + ' — ' + parts.join(', ') : '');
    }
    $('.collationfix-select-all').on('change', function() {
      $(this).closest('.collationfix-panel').find('.collationfix-check').prop('checked', $(this).is(':checked'));
      updateSelection();
    });
    $('.collationfix-check').on('change', updateSelection);
    updateSelection();

    $('.collationfix-toggle').on('click', function(e) {
      e.preventDefault();
      $('#' + $(this).data('target').replace(/([^A-Za-z0-9_-])/g, '\\$1')).toggle();
    });

    $('#collationfix-download').on('click', function() {
      if (!$('.collationfix-check:checked').length) {
        CRM.alert(ts('Select at least one table to download.'), '', 'error');
        return false;
      }
    });

    $('#collationfix-form').on('submit', function() {
      if (!$('.collationfix-check:checked').length) {
        CRM.alert(ts('Select at least one table to convert.'), '', 'error');
        return false;
      }
    });
  });
</script>
{/literal}
