function escapeHtmlAttr(value) {
    return String(value)
    .replace(/&/g, '&amp;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
}

function updateAddMachineButtonState() {
    const selectEl = document.getElementById('machine-type-select');
    const addBtn = document.getElementById('add-machine-btn');
    if (!selectEl || !addBtn) return;
    addBtn.disabled = selectEl.options.length === 0;
}

function removeExistingMachineOptions() {
    const container = document.getElementById('form-items');
    const selectEl = document.getElementById('machine-type-select');

    if (!container || !selectEl) return;

    const machineInputs = container.querySelectorAll('input[name^="machines["]');

    machineInputs.forEach(input => {
        const match = input.name.match(/machines\[(.*?)\]/);
        if (match && match[1]) {
            const machineName = match[1];

            for (let i = 0; i < selectEl.options.length; i++) {
                if (selectEl.options[i].value === machineName) {
                    selectEl.remove(i);
                    break;
                }
            }
        }
    });

    updateAddMachineButtonState();
}

function addMachineFormRow() {
    const container = document.getElementById('form-items');
    const selectEl = document.getElementById('machine-type-select');
    if (!container || !selectEl) return;

    const selectedIndex = selectEl.selectedIndex;
    if (selectedIndex === -1) return;

    const selectedOption = selectEl.options[selectedIndex];
    const machineName = selectedOption.value;

    selectEl.remove(selectedIndex);

    const safeName = escapeHtmlAttr(machineName);
    const newMachineSelectorRow = document.createElement('div');
    newMachineSelectorRow.className = 'form-row';
    newMachineSelectorRow.innerHTML = `
    <div class="form-label-col">
    <label for="machine-${safeName}">Number of ${safeName}'s:</label>
    </div>
    <div class="form-input-col">
    <input type="number" min="0" id="machine-${safeName}" class="lab-input" name="machines[${safeName}]" required>
    <button type="button" class="action-btn" onclick="removeMachineFormRow(this, '${safeName}')">Remove</button>
    </div>
    `;

    container.appendChild(newMachineSelectorRow);
    updateAddMachineButtonState();
}

function removeMachineFormRow(button, machineName) {
    const row = button.closest('.form-row');
    if (row) {
        row.remove();
    }

    const selectEl = document.getElementById('machine-type-select');
    if (selectEl) {
        const option = document.createElement('option');
        option.value = machineName;
        option.textContent = machineName;
        selectEl.appendChild(option);
    }

    updateAddMachineButtonState();
}

document.addEventListener('DOMContentLoaded', () => {
    removeExistingMachineOptions();
});
