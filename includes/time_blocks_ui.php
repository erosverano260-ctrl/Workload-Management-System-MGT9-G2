<?php
/** Plotting layer for faculty/schedule.php: blocks drawn on the grid, the add dialog, and drag / resize. */
function tb_render_blocks(array $blocks): void {
    foreach ($blocks as $b) {
        if ($b['status'] === 'Rejected') continue;
        $s = timeToMin($b['start_time']); $e = timeToMin($b['end_time']);
        $col = 3 + array_search($b['day_of_week'], FAC_DAYS, true);
        $r1 = $s < 720 ? 2 + intdiv($s - 420, 30) : 13 + intdiv($s - 780, 30);
        $r2 = $r1 + intdiv($e - $s, 30);
        $state = $b['remove_requested'] ? 'Removal waiting' : ($b['status'] === 'Pending' ? ($b['replaces_id'] ? 'New time waiting' : 'Waiting for chair') : 'Approved');
        $cls = 'wl-blk ' . ($b['remove_requested'] ? 'removing' : strtolower($b['status']));
        echo '<div class="' . $cls . '" draggable="' . ($b['remove_requested'] ? 'false' : 'true') . '" data-id="' . (int)$b['block_id'] . '" data-curr-col="' . $col . '" data-curr-r1="' . $r1 . '" data-curr-r2="' . $r2
            . '" data-orig-col="' . $col . '" data-orig-r1="' . $r1 . '" data-orig-r2="' . $r2 . '" data-orig-day="' . h($b['day_of_week']) . '" data-orig-start="' . $s . '" data-orig-end="' . $e
            . '" data-day="' . h($b['day_of_week']) . '" data-start="' . $s . '" data-end="' . $e
            . '" data-status="' . h($b['status']) . '" data-state="' . h($state) . '" data-item-type="' . h($b['item_type']) . '" data-item-key="' . h($b['item_key']) . '" data-item-name="' . h($b['item_name']) . '" data-remove-requested="' . (int)$b['remove_requested']
            . '" style="grid-column:' . $col . ';grid-row:' . $r1 . ' / ' . $r2 . ';--wl:' . h(tb_block_color($b['item_type'], $b['block_color'] ?? null) ?? TB_COLORS[$b['item_type']]) . '" title="' . h($b['item_name'] . ' · ' . rangeLabel($b['start_time'], $b['end_time']) . ' · ' . $state) . '">'
            . ($b['remove_requested'] ? '' : '<button type="button" class="wl-x no-print" aria-label="Remove block">×</button>')
            . '<strong>' . h($b['item_name']) . '</strong><span>' . h(rangeLabel($b['start_time'], $b['end_time'])) . '</span><span class="no-print">' . $state . '</span>'
            . ($b['remove_requested'] ? '' : '<i class="wl-rz no-print"></i>') . '</div>';
    }
}

function tb_render_tools(array $catalog, array $blocks): void {
    $rejected = array_filter($blocks, fn($b) => $b['status'] === 'Rejected'); ?>
<style>
 .wl-tools{position:sticky;top:0;z-index:30;margin:0 0 12px;padding:10px 14px;border:1px solid var(--border);border-radius:12px;background:#fff;max-height:45vh;overflow:auto}
 .wl-palette{display:flex;flex-wrap:wrap;gap:8px;margin:10px 0 0}
 .wl-chip{border:1px solid rgba(15,23,42,.25);border-radius:8px;padding:7px 11px;font:600 13px/1.2 inherit;background:var(--wl);color:#0f172a;cursor:grab}
 .wl-custom-chip{display:inline-flex;align-items:stretch;border-radius:8px;background:var(--wl)}
 .wl-custom-chip .wl-chip{border-radius:8px 0 0 8px}
 .wl-custom-chip.is-disabled .wl-chip{cursor:not-allowed;opacity:.65}
 .wl-custom-remove{border:1px solid rgba(15,23,42,.25);border-left:0;border-radius:0 8px 8px 0;padding:0 8px;background:var(--wl);color:#0f172a;font:700 16px/1 inherit;cursor:pointer}
 .wl-custom-remove:disabled{cursor:not-allowed;opacity:.55}
 .wl-blk{position:relative;z-index:5;margin:1px;padding:2px 18px 2px 5px;border-radius:6px;background:var(--wl);border:1px solid rgba(15,23,42,.45);font-size:10.5px;line-height:1.2;color:#0f172a;display:flex;flex-direction:column;overflow:hidden;cursor:grab;user-select:none}
 .wl-blk.pending{border:2px dashed #b45309;opacity:.85}
 .wl-blk.is-modified{outline:2px solid #1d4ed8;outline-offset:1px}
 .wl-blk.local-change{border:2px dashed #1d4ed8;opacity:.9}
 .wl-blk.removing{background:repeating-linear-gradient(45deg,var(--wl),var(--wl) 6px,#fecaca 6px,#fecaca 12px);cursor:default}
 .wl-x{position:absolute;top:1px;right:1px;width:17px;height:17px;border:0;border-radius:4px;background:rgba(255,255,255,.8);cursor:pointer;line-height:1;padding:0}
 .wl-rz{position:absolute;left:0;right:0;bottom:0;height:7px;cursor:ns-resize;background:rgba(15,23,42,.18);touch-action:none}
 .wl-dialog{border:0;border-radius:12px;padding:20px;width:min(380px,92vw);box-shadow:0 20px 50px rgba(0,0,0,.3)}
 .wl-dialog label{display:block;margin:0 0 10px;font-size:13px;font-weight:600}
 .wl-dialog select{width:100%;height:36px;margin-top:4px}
 .wl-dialog input[type="text"]{width:100%;height:36px;margin-top:4px;padding:0 8px;box-sizing:border-box}
 .wl-dialog input[type="color"]{width:100%;height:38px;margin-top:4px;padding:3px;box-sizing:border-box;cursor:pointer}
 .wl-custom-name{display:none}
 .wl-custom-name.is-visible{display:block}
 .wl-days{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 12px;font-size:13px}
 .wl-days label{display:flex;gap:4px;font-weight:400;margin:0}
 .wl-error{color:#b91c1c;font-size:13px;min-height:18px}
 @media print{.wl-blk.pending{display:none}.wl-blk{padding:2px 4px;font-size:7.5px}}
</style>
<div class="wl-tools no-print">
  <h3 style="margin:0">Plot other functions and designations</h3>
  <div class="wl-palette">
    <?php foreach (TB_FUNCTIONS as $k => $n): ?><span role="button" tabindex="0" class="wl-chip" draggable="true" data-item="function:<?= $k ?>" style="--wl:<?= TB_COLORS['function'] ?>"><?= h($n) ?></span><?php endforeach; ?>
    <?php foreach ($catalog as $d):
        if (in_array((int)$d['designation_id'], [1, 2], true)) continue; ?>
    <span role="button" tabindex="0" class="wl-chip" draggable="true" data-item="designation:<?= (int)$d['designation_id'] ?>" style="--wl:<?= TB_COLORS['designation'] ?>"><?= h($d['name']) ?> (<?= h(nf($d['hours'])) ?> hrs)</span>
    <?php endforeach; ?>
    <?php
    $customDesignations = [];
    foreach ($blocks as $block) {
        if ($block['item_type'] === 'designation' && strpos((string)$block['item_key'], 'custom_') === 0 && $block['status'] !== 'Rejected') {
            if (!isset($customDesignations[$block['item_key']])) {
                $customDesignations[$block['item_key']] = ['name' => $block['item_name'], 'removable' => false];
            }
            if (empty($block['remove_requested'])) $customDesignations[$block['item_key']]['removable'] = true;
        }
    }
    foreach ($customDesignations as $key => $designation): ?>
    <span class="wl-custom-chip<?= $designation['removable'] ? '' : ' is-disabled' ?>" data-custom-key="<?= h($key) ?>" data-custom-name="<?= h($designation['name']) ?>" style="--wl:<?= TB_COLORS['designation'] ?>">
      <span role="button" tabindex="<?= $designation['removable'] ? '0' : '-1' ?>" aria-disabled="<?= $designation['removable'] ? 'false' : 'true' ?>" class="wl-chip" draggable="<?= $designation['removable'] ? 'true' : 'false' ?>" data-item="designation:<?= h($key) ?>" data-custom-name="<?= h($designation['name']) ?>"><?= h($designation['name']) ?></span>
      <button type="button" class="wl-custom-remove" data-custom-key="<?= h($key) ?>" data-custom-name="<?= h($designation['name']) ?>" aria-label="Remove custom designation <?= h($designation['name']) ?>" title="<?= $designation['removable'] ? 'Remove this designation and all its plotted blocks' : 'Removal is already waiting for chair approval' ?>"<?= $designation['removable'] ? '' : ' disabled' ?>>×</button>
    </span>
    <?php endforeach; ?>
    <span role="button" tabindex="0" class="wl-chip" draggable="true" data-item="designation:custom" style="--wl:<?= TB_COLORS['designation'] ?>">+ Custom designation</span>
  </div>
  <?php foreach ($rejected as $b): ?>
  <p class="flash error" style="margin:10px 0 0">Rejected: <?= h($b['item_name'] . ', ' . $b['day_of_week'] . ' ' . rangeLabel($b['start_time'], $b['end_time'])) ?><?= $b['decision_note'] ? '. Note: ' . h($b['decision_note']) : '' ?>
    <button type="button" class="outline-btn wl-dismiss" data-id="<?= (int)$b['block_id'] ?>">Dismiss</button></p>
  <?php endforeach; ?>
</div>
<dialog class="wl-dialog no-print" id="wlDialog">
  <h3 style="margin:0 0 12px">Add a block</h3>
  <label>Item<select id="wlItem">
    <optgroup label="Other functions"><?php foreach (TB_FUNCTIONS as $k => $n): ?><option value="function:<?= $k ?>"><?= h($n) ?></option><?php endforeach; ?></optgroup>
    <?php if ($catalog): ?><optgroup label="Designations"><?php foreach ($catalog as $d): ?><option value="designation:<?= (int)$d['designation_id'] ?>"><?= h($d['name']) ?></option><?php endforeach; ?></optgroup><?php endif; ?>
    <?php if ($customDesignations): ?><optgroup label="My custom designations"><?php foreach ($customDesignations as $key => $designation): ?><option value="designation:<?= h($key) ?>" data-custom-name="<?= h($designation['name']) ?>"<?= $designation['removable'] ? '' : ' disabled' ?>><?= h($designation['name']) ?></option><?php endforeach; ?></optgroup><?php endif; ?>
    <option value="designation:custom">Custom designation (enter a name)</option>
  </select></label>
  <label class="wl-custom-name" id="wlCustomNameWrap">Designation name<input id="wlCustomName" type="text" maxlength="100" placeholder="Enter your designation type"></label>
  <div class="wl-days"><?php foreach (FAC_DAYS as $d): ?><label><input type="checkbox" value="<?= $d ?>"><?= substr($d, 0, 3) ?></label><?php endforeach; ?></div>
  <label>Start<select id="wlStart"></select></label>
  <label>End<select id="wlEnd"></select></label>
  <label>Block color<input id="wlColor" type="color" value="<?= TB_COLORS['function'] ?>"></label>
  <div class="wl-error" id="wlError" role="alert"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end"><button type="button" class="outline-btn" id="wlCancel">Cancel</button><button type="button" class="primary-btn" id="wlSave">Add to changes</button></div>
</dialog>
<?php }

function tb_render_script(): void { ?>
<script>
(() => {
    const grid = document.getElementById('facultyScheduleGrid'), dlg = document.getElementById('wlDialog');
    const $ = id => document.getElementById(id);
    const label = m => `${(Math.floor(m / 60) % 12) || 12}:${String(m % 60).padStart(2, '0')} ${m >= 720 ? 'PM' : 'AM'}`;
    const rowStart = r => r <= 11 ? 420 + (r - 2) * 30 : 780 + (r - 13) * 30;
    const lastRow = r => r <= 11 ? 12 : 25;
    const pendingCreates = new Map(), pendingChanges = new Map();
    let localSequence = 0, drag = null;

    function changes() {
        return [...pendingCreates.values(), ...pendingChanges.values()];
    }
    function announce() {
        document.dispatchEvent(new CustomEvent('faculty-workload-changes', {detail: {count: changes().length}}));
    }
    window.getFacultyTimeBlockChanges = changes;

    function updateCustomDesignationControls() {
        document.querySelectorAll('.wl-custom-chip').forEach(wrapper => {
            const key = wrapper.dataset.customKey;
            const name = (wrapper.dataset.customName || '').toLocaleLowerCase();
            const blocks = [...grid.querySelectorAll('.wl-blk[data-item-type="designation"]')]
                .filter(block => block.dataset.itemKey === key && block.dataset.status !== 'Rejected');
            const waiting = blocks.some(block => block.dataset.removeRequested === '1');
            const availableBlocks = blocks.filter(block => block.dataset.removeRequested !== '1' &&
                pendingChanges.get(Number(block.dataset.id))?.action !== 'delete');
            const availableCreates = [...pendingCreates.values()].filter(create =>
                create.type === 'designation' && create.key === 'custom' &&
                create.custom_name.toLocaleLowerCase() === name);
            const remove = wrapper.querySelector('.wl-custom-remove');
            const chip = wrapper.querySelector('.wl-chip');
            const hasUnstaged = availableBlocks.length > 0 || availableCreates.length > 0;
            const hasRemovalStaged = blocks.some(block =>
                pendingChanges.get(Number(block.dataset.id))?.action === 'delete');
            remove.disabled = !hasUnstaged;
            remove.title = hasUnstaged
                ? 'Remove this designation and all its plotted blocks'
                : hasRemovalStaged || waiting
                    ? 'Removal is already waiting for chair approval or submission'
                    : 'No plotted blocks remain for this designation';
            chip.setAttribute('aria-disabled', hasUnstaged && !waiting && !hasRemovalStaged ? 'false' : 'true');
            chip.draggable = hasUnstaged && !waiting && !hasRemovalStaged;
            chip.tabIndex = chip.draggable ? 0 : -1;
            wrapper.classList.toggle('is-disabled', !chip.draggable);
            const option = [...$('wlItem').options].find(item => item.value === `designation:${key}`);
            if (option) {
                option.disabled = !chip.draggable;
                if (option.disabled && option.selected) {
                    $('wlItem').value = $('wlItem').querySelector('option').value;
                    $('wlCustomName').value = '';
                    setCustomNameVisibility();
                }
            }
        });
    }

    function stageBlockDelete(block) {
        if (block.dataset.localId) {
            pendingCreates.delete(block.dataset.localId);
            block.remove();
            return;
        }
        const id = Number(block.dataset.id);
        pendingChanges.set(id, {action: 'delete', block_id: id});
        block.classList.add('removing', 'is-modified');
        block.draggable = false;
        const state = block.querySelector('span.no-print');
        if (state) state.textContent = 'Removal ready to send';
    }

    function stageMove(block, day, start, end) {
        const col = 3 + ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'].indexOf(day);
        const r1 = start < 720 ? 2 + Math.floor((start - 420) / 30) : 13 + Math.floor((start - 780) / 30);
        const r2 = r1 + (end - start) / 30;
        block.dataset.currCol = col;
        block.dataset.currR1 = r1;
        block.dataset.currR2 = r2;
        block.dataset.day = day;
        block.dataset.start = start;
        block.dataset.end = end;
        block.style.gridColumn = String(col);
        block.style.gridRow = `${r1} / ${r2}`;
        const timeLabel = block.querySelector('span');
        if (timeLabel) timeLabel.textContent = `${label(start)} - ${label(end)}`;
        const changed = block.dataset.localId || day !== block.dataset.origDay || start !== Number(block.dataset.origStart) || end !== Number(block.dataset.origEnd);
        block.classList.toggle('is-modified', Boolean(changed));
        const state = block.querySelector('span.no-print');
        if (state) state.textContent = changed ? 'Ready to send' : block.dataset.state;

        if (block.dataset.localId) {
            const create = pendingCreates.get(block.dataset.localId);
            if (create) {
                create.days = [day];
                create.start = start;
                create.end = end;
            }
        } else {
            const id = Number(block.dataset.id);
            const changed = day !== block.dataset.origDay || start !== Number(block.dataset.origStart) || end !== Number(block.dataset.origEnd);
            if (changed) pendingChanges.set(id, {action: 'move', block_id: id, day, start, end});
            else pendingChanges.delete(id);
        }
        announce();
    }

    function makeLocalBlock(create) {
        const col = 3 + ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'].indexOf(create.days[0]);
        const r1 = create.start < 720 ? 2 + Math.floor((create.start - 420) / 30) : 13 + Math.floor((create.start - 780) / 30);
        const r2 = r1 + (create.end - create.start) / 30;
        const block = document.createElement('div');
        block.className = 'wl-blk local-change';
        block.draggable = true;
        block.dataset.localId = create.local_id;
        block.dataset.currCol = col;
        block.dataset.currR1 = r1;
        block.dataset.currR2 = r2;
        block.dataset.day = create.days[0];
        block.dataset.start = create.start;
        block.dataset.end = create.end;
        block.style.gridColumn = String(col);
        block.style.gridRow = `${r1} / ${r2}`;
        block.style.setProperty('--wl', create.color);
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'wl-x no-print';
        remove.setAttribute('aria-label', 'Remove block');
        remove.textContent = '×';
        const name = document.createElement('strong');
        name.textContent = create.name;
        const time = document.createElement('span');
        time.textContent = `${label(create.start)} - ${label(create.end)}`;
        const state = document.createElement('span');
        state.className = 'no-print';
        state.textContent = 'Ready to send';
        const resize = document.createElement('i');
        resize.className = 'wl-rz no-print';
        block.append(remove, name, time, state, resize);
        grid.append(block);
    }

    function resetChanges() {
        pendingCreates.forEach(create => {
            const block = grid.querySelector(`.wl-blk[data-local-id="${create.local_id}"]`);
            if (block) block.remove();
        });
        pendingCreates.clear();
        pendingChanges.clear();
        grid.querySelectorAll('.wl-blk[data-id]').forEach(block => {
            const col = Number(block.dataset.origCol), r1 = Number(block.dataset.origR1), r2 = Number(block.dataset.origR2);
            block.dataset.currCol = col;
            block.dataset.currR1 = r1;
            block.dataset.currR2 = r2;
            block.dataset.day = block.dataset.origDay;
            block.dataset.start = block.dataset.origStart;
            block.dataset.end = block.dataset.origEnd;
            block.style.gridColumn = String(col);
            block.style.gridRow = `${r1} / ${r2}`;
            block.classList.remove('is-modified');
            block.classList.toggle('removing', block.dataset.removeRequested === '1');
            block.draggable = block.dataset.removeRequested !== '1';
            const state = block.querySelector('span.no-print');
            if (state) state.textContent = block.dataset.state;
        });
        document.querySelectorAll('.wl-dismiss.is-modified').forEach(button => button.classList.remove('is-modified'));
        updateCustomDesignationControls();
        announce();
    }
    window.resetFacultyTimeBlockChanges = resetChanges;

    function setCustomNameVisibility() {
        const [type, key] = $('wlItem').value.split(':');
        const custom = type === 'designation' && (key === 'custom' || key.indexOf('custom_') === 0);
        $('wlCustomNameWrap').classList.toggle('is-visible', custom);
        if (custom && !$('wlCustomName').value) {
            const option = $('wlItem').selectedOptions[0];
            $('wlCustomName').value = option.dataset.customName || '';
        }
    }

    const times = [];
    for (let m = 420; m <= 1140; m += 30) if (m <= 720 || m >= 780) times.push(m);
    times.forEach(m => { if (m !== 720 && m < 1140) $('wlStart').add(new Option(label(m), m)); });
    function fillEnd(keep) {
        const start = +$('wlStart').value, max = start < 720 ? 720 : 1140;
        $('wlEnd').length = 0;
        for (let m = start + 30; m <= max; m += 30) $('wlEnd').add(new Option(label(m), m));
        $('wlEnd').value = Math.min(keep || start + 60, max);
    }
    $('wlStart').addEventListener('change', () => fillEnd());
    $('wlItem').addEventListener('change', () => {
        $('wlCustomName').value = '';
        setCustomNameVisibility();
        $('wlColor').value = $('wlItem').value.startsWith('function:') ? '<?= TB_COLORS['function'] ?>' : '<?= TB_COLORS['designation'] ?>';
    });

    function openDialog(day, start, item, customName) {
        if (item) $('wlItem').value = item;
        $('wlCustomName').value = customName || '';
        setCustomNameVisibility();
        $('wlColor').value = $('wlItem').value.startsWith('function:') ? '<?= TB_COLORS['function'] ?>' : '<?= TB_COLORS['designation'] ?>';
        dlg.querySelectorAll('.wl-days input').forEach(checkbox => checkbox.checked = checkbox.value === day);
        $('wlStart').value = start;
        fillEnd();
        $('wlError').textContent = '';
        $('wlSave').disabled = false;
        dlg.showModal();
    }
    $('wlCancel').addEventListener('click', () => dlg.close());
    $('wlSave').addEventListener('click', () => {
        const [type, key] = $('wlItem').value.split(':');
        const days = [...dlg.querySelectorAll('.wl-days input:checked')].map(checkbox => checkbox.value);
        const customName = $('wlCustomName').value.trim();
        if (!days.length) { $('wlError').textContent = 'Choose at least one day.'; return; }
        if (type === 'designation' && (key === 'custom' || key.indexOf('custom_') === 0) && !customName) {
            $('wlError').textContent = 'Enter a designation name.';
            return;
        }
        const selected = $('wlItem').selectedOptions[0];
        const name = type === 'function' ? selected.textContent : (customName || selected.textContent);
        const color = $('wlColor').value;
        if (!/^#[0-9a-f]{6}$/i.test(color)) { $('wlError').textContent = 'Choose a valid block color.'; return; }
        days.forEach(day => {
            const create = {
                action: 'create',
                local_id: `new-${++localSequence}`,
                type,
                key: type === 'designation' && (key === 'custom' || key.indexOf('custom_') === 0) ? 'custom' : key,
                custom_name: type === 'designation' && (key === 'custom' || key.indexOf('custom_') === 0) ? customName : '',
                name,
                days: [day],
                start: +$('wlStart').value,
                end: +$('wlEnd').value,
                color
            };
            pendingCreates.set(create.local_id, create);
            makeLocalBlock(create);
        });
        updateCustomDesignationControls();
        dlg.close();
        announce();
    });

    document.querySelectorAll('.wl-chip').forEach(chip => {
        const open = () => {
            if (chip.getAttribute('aria-disabled') === 'true') return;
            openDialog('Monday', 420, chip.dataset.item, chip.dataset.customName || '');
        };
        chip.addEventListener('click', open);
        chip.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); open(); }
        });
    });
    document.querySelectorAll('.wl-custom-remove').forEach(button => button.addEventListener('click', event => {
        event.preventDefault();
        event.stopPropagation();
        const key = button.dataset.customKey, name = button.dataset.customName || '';
        const blocks = [...grid.querySelectorAll('.wl-blk[data-item-type="designation"]')]
            .filter(block => block.dataset.itemKey === key && block.dataset.status !== 'Rejected' &&
                block.dataset.removeRequested !== '1');
        const matchingCreates = [...pendingCreates.values()].filter(create =>
            create.type === 'designation' && create.key === 'custom' &&
            create.custom_name.toLocaleLowerCase() === name.toLocaleLowerCase());
        if (!blocks.length && !matchingCreates.length) return;
        if (!confirm(`Remove "${name}" and all its plotted blocks? This will be included with your other changes when you click Send All Changes.`)) return;
        matchingCreates.forEach(create => {
            const localBlock = grid.querySelector(`.wl-blk[data-local-id="${create.local_id}"]`);
            if (localBlock) localBlock.remove();
            pendingCreates.delete(create.local_id);
        });
        blocks.sort((a, b) => (a.dataset.status === 'Pending' ? 0 : 1) - (b.dataset.status === 'Pending' ? 0 : 1));
        blocks.forEach(stageBlockDelete);
        updateCustomDesignationControls();
        announce();
    }));
    document.querySelectorAll('.wl-dismiss').forEach(button => button.addEventListener('click', () => {
        if (!confirm('Dismiss this rejected block? It will be removed when you send all changes.')) return;
        pendingChanges.set(Number(button.dataset.id), {action: 'delete', block_id: Number(button.dataset.id)});
        button.classList.add('is-modified');
        announce();
    }));

    document.addEventListener('dragstart', event => {
        const chip = event.target.closest('.wl-chip'), block = event.target.closest('.wl-blk');
        if (chip && chip.getAttribute('aria-disabled') === 'true') { event.preventDefault(); return; }
        drag = chip ? {item: chip.dataset.item, customName: chip.dataset.customName || ''} : block && block.draggable ? {block} : null;
        if (drag) event.dataTransfer.setData('text/plain', 'wl');
        if (block) setTimeout(() => grid.querySelectorAll('.wl-blk').forEach(item => item.style.pointerEvents = 'none'), 0);
    });
    document.addEventListener('dragend', () => {
        drag = null;
        grid.querySelectorAll('.wl-blk').forEach(block => block.style.pointerEvents = '');
    });
    grid.querySelectorAll('.grid-slot').forEach(slot => {
        slot.addEventListener('dragover', event => { if (drag) { event.preventDefault(); slot.classList.add('drag-over'); } });
        slot.addEventListener('dragleave', () => slot.classList.remove('drag-over'));
        slot.addEventListener('drop', event => {
            slot.classList.remove('drag-over');
            if (!drag) return;
            event.preventDefault();
            const start = +slot.dataset.startMin, day = slot.dataset.day;
            if (drag.item) { openDialog(day, start, drag.item, drag.customName); return; }
            const span = Number(drag.block.dataset.currR2) - Number(drag.block.dataset.currR1);
            stageMove(drag.block, day, start, start + span * 30);
        });
        slot.addEventListener('click', () => {
            if (document.querySelector('.tt-entry.is-selected')) return;
            openDialog(slot.dataset.day, +slot.dataset.startMin);
        });
    });
    grid.addEventListener('click', event => {
        const remove = event.target.closest('.wl-x');
        if (!remove) return;
        const block = remove.closest('.wl-blk');
        if (!confirm('Remove this block? It will be included with your other changes when you click Send All Changes.')) return;
        if (block.dataset.localId) {
            stageBlockDelete(block);
        } else {
            stageBlockDelete(block);
        }
        updateCustomDesignationControls();
        announce();
    });
    grid.addEventListener('pointerdown', event => {
        const handle = event.target.closest('.wl-rz');
        if (!handle) return;
        event.preventDefault();
        const block = handle.parentElement, r1 = Number(block.dataset.currR1), r2 = Number(block.dataset.currR2);
        const col = Number(block.dataset.currCol), y = event.clientY;
        const cells = grid.querySelectorAll('.grid-slot[data-col="' + col + '"]');
        const px = cells[1].getBoundingClientRect().top - cells[0].getBoundingClientRect().top;
        let end = r2;
        block.draggable = false;
        const move = moveEvent => {
            end = Math.max(r1 + 1, Math.min(lastRow(r1), r2 + Math.round((moveEvent.clientY - y) / px)));
            block.style.gridRow = `${r1} / ${end}`;
        };
        const up = () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', up);
            block.draggable = block.dataset.removeRequested !== '1' && !block.classList.contains('removing');
            if (end !== r2) {
                const start = rowStart(r1);
                stageMove(block, cells[0].dataset.day, start, start + (end - r1) * 30);
            }
        };
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', up);
    });
    announce();
    updateCustomDesignationControls();
})();
</script>
<?php }
