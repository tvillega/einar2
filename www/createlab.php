<?php

$labDataExists  = false;
$queryStringSet = false;

$machines = [];

if ($_SERVER["REQUEST_METHOD"] == "POST") {

  $labName           = $_POST['lab_name'] ?? '';
  $labNameNormalized = preg_replace('/[^a-zA-Z0-9-]/', '_', $labName);
  $labDir            = $_SERVER['DOCUMENT_ROOT'] . '/labs/' . $labNameNormalized;

  if (!is_dir($labDir)) {
    mkdir($labDir, 0755, true);
  }

  $switches  = isset($_POST['switches']) ? (int)$_POST['switches'] : 0;
  $machines  = isset($_POST['machines']) ? $_POST['machines']      : [];

  if ($switches == 0) {
    $switches = 1;
  }

  $data = [
    'lab_name'  => $labName,
    'lab_normalized' => $labNameNormalized,
    'lab_dir'   => $labDir,
    'switches'  => $switches,
    'machines'  => $machines
  ];

  file_put_contents($labDir . '/lab.json', json_encode($data, JSON_PRETTY_PRINT));

  /* Redirect to myself */
  header("Location: " . $_SERVER['PHP_SELF'] . "?laboratory=" . urlencode($labNameNormalized));

} else if (isset($_GET['laboratory'])) {

  $labNameNormalized = preg_replace('/[^a-zA-Z0-9-]/', '_', $_GET['laboratory']);
  $jsonPath          = $_SERVER['DOCUMENT_ROOT'] . '/labs/' . $labNameNormalized . '/lab.json';
    
  if (file_exists($jsonPath)) {
    $labDataExists  = true;
    $labData        = json_decode(file_get_contents($jsonPath), true);
    $queryStringSet = true;
    $queryString    = '?laboratory=' . urlencode($labNameNormalized);
  }

}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Create a new lab</title>
    <style>
        body {
            padding: 20px;
        }
        .form-table {
            display: table;
            margin-bottom: 15px;
        }
        .form-row {
            display: table-row;
        }
        .form-cell {
            display: table-cell;
            padding: 5px;
        }
    </style>
</head>
<body>

    <?php
      // Default archetypes available on the image
      foreach (glob('archetypes/service-*.yml') as $archetype) {
        if ($archetype == '.' || $archetype == '..') continue;
        $machine = str_replace("archetypes/service-", "", $archetype);
        $machine = str_replace(".yml", "", $machine);
        if ($machine == "custom") continue;
        $machines[] = $machine;
      }
      // Machines defined by the user on the bind mount
      foreach (glob('config/machines/*.ini') as $customMachine) {
        if ($customMachine == '.' || $customMachine == '..') continue;
        $machine = str_replace("config/machines/", "", $customMachine);
        $machine = str_replace(".ini", "", $machine);
        $machines[] = $machine;
      }

    ?>

    <!-- Send POST with form data to myself (executes the code at the top)  -->
    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">

        <?php if ($queryStringSet): ?>
            <h1>Editing lab <?php echo $labData['lab_name']; ?></h1>
        <?php else: ?>
            <h1>Create a new lab</h1>
        <?php endif; ?>

        <h2>Step 1 of 4</h2>
        <p>Note that you need a switch to connect two devices. Think of it as if you have no crossover cables and surplus of switches.</p>
        
        <div id="form-items" class="form-table">

            <div class="form-row">
                <div class="form-cell">
                    <label for="lab_name">Lab name:</label>
                </div>
                <div class="form-cell">
                    <input type="text" id="lab_name" name="lab_name"
                           value="<?php echo $labDataExists ? htmlspecialchars($labData['lab_name']) : ''; ?>"
                           required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-cell">
                    <label for="switches">Number of switches:</label>
                </div>
                <div class="form-cell">
                    <input type="number" min="0" id="switches" name="switches"
                           value="<?php echo $labDataExists ? htmlspecialchars($labData['switches']) : ''; ?>"
                           required>
                </div>
            </div>

            <?php if (!empty($labData['machines'])): ?>
                <?php foreach ($labData['machines'] as $name => $num): ?>
                    <div class="form-row">
                        <div class="form-cell">
                            <label for="<?php echo htmlspecialchars($name); ?>">Number of <?php echo htmlspecialchars($name); ?>'s:</label>
                        </div>
                        <div class="form-cell">
                            <input type="number" min="0"
                                   id="<?php echo htmlspecialchars($name); ?>"
                                   name="machines[<?php echo htmlspecialchars($name); ?>]"
                                   value="<?php echo htmlspecialchars($num); ?>"
                                   required>
                            <button type="button" onclick="removeMachineFormRow(this, '<?php echo htmlspecialchars($name); ?>')">Remove</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

        </div>

        <div class="controls-row" style="margin-top: 10px;">
            <button type="button" id="add-machine-btn" onclick="addMachineFormRow()">Add machine type</button>
            <select id="machine-type-select">
                <?php foreach ($machines as $machine): ?>
                    <option value="<?php echo htmlspecialchars($machine); ?>"><?php echo htmlspecialchars($machine); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit">Submit</button>
    </form>

    <?php if ($labDataExists): ?>
        <hr>
        <div id="results">

            <h2>Laboratory loaded</h2>
            <p>The following configuration has been saved. To update its values, fill the form and submit it again.</p>

            <div style="display: table; width: 40%;">
                
            <div style="display: table-row;">
                <div style="display: table-cell; padding: 5px; font-weight: bold;">Name:</div>
                <div style="display: table-cell; padding: 5px;">
                    <?php echo htmlspecialchars($labData['lab_name']); ?>
                </div>
            </div>

            <div style="display: table-row;">
                <div style="display: table-cell; padding: 5px; font-weight: bold;">Directory:</div>
                <div style="display: table-cell; padding: 5px;">
                    <?php echo htmlspecialchars($labData['lab_dir']); ?>
                </div>
            </div>

            <div style="display: table-row;">
                <div style="display: table-cell; padding: 5px; font-weight: bold;">Switches:</div>
                <div style="display: table-cell; padding: 5px;">
                    <?php echo htmlspecialchars($labData['switches']); ?>
                </div>
            </div>

            <?php foreach ($labData['machines'] as $name => $num): ?>
                <div style="display: table-row;">
                    <div style="display: table-cell; padding: 5px; font-weight: bold;"><?php echo htmlspecialchars($name); ?>'s:</div>
                    <div style="display: table-cell; padding: 5px;">
                        <?php echo htmlspecialchars($num); ?>
                    </div>
                </div>
            <?php endforeach; ?>

        </div>
    <?php endif; ?>

    <div style="margin-top: 15px;">
        <a href="/index.php">Home</a>
        <?php if ($queryStringSet): ?>
            | <a href="/setupnetworks.php<?php echo $queryString; ?>">Next (Setup Interfaces)</a>
        <?php else: ?>
            | <span style="color: gray; cursor: not-allowed;" title="Submit a laboratory first">Next (Setup Interfaces)</span>
        <?php endif; ?>
    </div>

</body>
<script>
  const machines = <?php echo json_encode($machines); ?>;

  function updateAddMachineButtonState() {
    const selectEl = document.getElementById('machine-type-select');
    const addBtn = document.getElementById('add-machine-btn');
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
    const selectedIndex = selectEl.selectedIndex;

    if (selectedIndex === -1) return;

    const selectedOption = selectEl.options[selectedIndex];
    const machineName = selectedOption.value;

    selectEl.remove(selectedIndex);

    const newMachineSelectorRow = document.createElement('div');
    newMachineSelectorRow.className = 'form-row';
    newMachineSelectorRow.innerHTML = `
        <div class="form-cell">
            <label>Number of ${machineName}'s:</label>
        </div>
        <div class="form-cell">
            <input type="number" min="0" name="machines[${machineName}]" required>
            <button type="button" onclick="removeMachineFormRow(this, '${machineName}')">Remove</button>
        </div>
    `;

    container.appendChild(newMachineSelectorRow);
    updateAddMachineButtonState();
  }

  function removeMachineFormRow(button, machineName) {
    button.closest('.form-row').remove();

    const selectEl = document.getElementById('machine-type-select');
    const option = document.createElement('option');
    option.value = machineName;
    option.textContent = machineName;
    selectEl.appendChild(option);
    updateAddMachineButtonState();
  }

  document.addEventListener('DOMContentLoaded', () => {
    removeExistingMachineOptions();
  });
</script>
</html>
