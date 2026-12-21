const dragStates = new WeakMap();

const rowElements = (root) => Array.from(
    root.querySelectorAll('tr[data-checklist-sort-id]'),
);

const rowIds = (root) => rowElements(root)
    .map((row) => Number(row.dataset.checklistSortId));

const setStatus = (root, status) => {
    root.dispatchEvent(new CustomEvent('checklist-sort-status', {
        bubbles: true,
        detail: status,
    }));
};

const clearDrag = (root, state) => {
    state.draggedRow?.classList.remove('manual-checklist-is-dragging');
    state.placeholder?.remove();
    dragStates.delete(root);
};

const restoreOrder = (root, ids) => {
    const rowsById = new Map(
        rowElements(root).map((row) => [Number(row.dataset.checklistSortId), row]),
    );

    ids.forEach((id) => {
        const row = rowsById.get(id);

        if (row) {
            root.querySelector('tbody').appendChild(row);
        }
    });
};

window.checklistSorter = {
    startDrag(event, row, root) {
        if (!event.dataTransfer || !row || !root) {
            return;
        }

        const state = {
            draggedRow: row,
            originalOrder: rowIds(root),
            placeholder: row.cloneNode(true),
        };
        state.placeholder.removeAttribute('wire:key');
        state.placeholder.removeAttribute('data-checklist-sort-id');
        state.placeholder.querySelectorAll('button').forEach((button) => button.remove());
        state.placeholder.classList.add('manual-checklist-sort-placeholder');
        state.placeholder.setAttribute('aria-hidden', 'true');
        state.placeholder.style.height = `${row.getBoundingClientRect().height}px`;

        const handle = event.currentTarget;
        const handleBounds = handle.getBoundingClientRect();
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', row.dataset.checklistSortId);
        event.dataTransfer.setDragImage(handle, handleBounds.width / 2, handleBounds.height / 2);

        row.parentNode.insertBefore(state.placeholder, row);
        row.classList.add('manual-checklist-is-dragging');
        dragStates.set(root, state);
    },

    dragOver(event, root) {
        const state = dragStates.get(root);

        if (!state) {
            return;
        }

        const target = event.target.closest('tr[data-checklist-sort-id]');

        if (!target || target === state.draggedRow) {
            return;
        }

        const bounds = target.getBoundingClientRect();
        const insertAfter = event.clientY > bounds.top + bounds.height / 2;
        const nextElement = insertAfter ? target.nextElementSibling : target;

        if (nextElement !== state.placeholder) {
            target.parentNode.insertBefore(state.placeholder, nextElement);
        }
    },

    async drop(wire, root) {
        const state = dragStates.get(root);

        if (!state) {
            return;
        }

        state.placeholder.parentNode.insertBefore(state.draggedRow, state.placeholder);
        clearDrag(root, state);

        const orderedIds = rowIds(root);

        if (orderedIds.every((id, index) => id === state.originalOrder[index])) {
            return;
        }

        setStatus(root, 'Menyimpan urutan...');

        try {
            await wire.call('saveChecklistOrder', orderedIds);
            setStatus(root, 'Urutan tersimpan.');
            setTimeout(() => setStatus(root, ''), 2500);
        } catch (error) {
            restoreOrder(root, state.originalOrder);
            setStatus(root, 'Gagal menyimpan urutan.');
            throw error;
        }
    },

    cancelDrag(root) {
        const state = dragStates.get(root);

        if (!state) {
            return;
        }

        restoreOrder(root, state.originalOrder);
        clearDrag(root, state);
    },
};
