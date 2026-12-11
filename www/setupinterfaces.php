<?php

/* Global variables */
$validForm         = true;
$formSubmitted     = false;
$queryStringSet    = false;
$queryString       = null;

/* Laboratory configurations */
$labName           = $_GET['laboratory'];
$labNameNormalized = preg_replace('/[^a-zA-Z0-9-]/', '_', $labName);
$labPath           = $_SERVER['DOCUMENT_ROOT'] . '/labs/' . $labNameNormalized;
$labFile           = $labPath . "/lab.json";
$jsonRaw           = file_get_contents($labFile);
$labData           = json_decode($jsonRaw, true);

$switchesNumber    = $labData['switches'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

  $queryStringSet = true;
  $queryString    = '?laboratory=' . urlencode($labNameNormalized);

  $services = [];

  /* Retrieve interfaces data */

  if (isset($_POST)) {
      $services = $_POST;
      foreach ($services as $machineTypeKey => &$machinesById) {
          if (!is_array($machinesById)) continue;
          foreach ($machinesById as $machineId => &$interfaceConfig) {
              if (is_array($interfaceConfig) && isset($interfaceConfig['name']) && is_string($interfaceConfig['name'])) {
                  $interfaceConfig['name'] = preg_replace('/[^a-zA-Z0-9_]/', '-', $interfaceConfig['name']);
              }
          }
      }
  }

  file_put_contents($labPath . '/services.json', json_encode($services, JSON_PRETTY_PRINT));

  /* Redirect to myself */
  header("Location: " . $_SERVER['PHP_SELF'] . "?laboratory=" . urlencode($labNameNormalized) . "&submitted");

} else if (isset($_GET['submitted'])) {

  $jsonFile          = $_SERVER['DOCUMENT_ROOT'] . '/labs/' . $labNameNormalized . '/services.json';
  $jsonRaw           = file_get_contents($jsonFile, true);
  $servicesData      = json_decode($jsonRaw, true);

  $queryStringSet    = true;
  $queryString       = '?laboratory=' . urlencode($labNameNormalized);
  $formSubmitted     = true;

}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Setup interfaces</title>
    <style>
        body {
            padding: 20px;
        }
        .form-group {
            padding: 5px 0px;
        }
        .form-group label {
            padding-right: 10px;
        }
        .submit-container {
            padding-top: 15px;
        }
        .output-container {
            padding: 10px;
            text-align: left;
        }
    </style>
</head>
<body>

    <!-- Send POST with form data to myself (executes the code at the top)  -->
    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . "?laboratory=" . $_GET['laboratory']; ?>" method="post">

    <h1><?php echo (($queryStringSet) ? "Editing " : "Setup ") . $labData['lab_name'] . " interfaces"; ?></h1>
    <h2>Step 3 of 4</h2>

    <?php
    $servicesFileFound = $_SERVER['DOCUMENT_ROOT'] . '/labs/' . $labNameNormalized . '/services.json';
    if (file_exists($servicesFileFound) && $formSubmitted) {
        echo '    <p>Note that the services editor (step 4) relies on the number of interfaces you set here.</p>';
    }
    ?>

    <?php
        foreach ($labData['machines'] as $machineName => $machineNumber):

          $machineType  = $machineName . "Type";
          $machineTitle = strtoupper($machineName) . "'s";

          if ($formSubmitted) {
            $allSubmittedNames = [];
            foreach ($servicesData[$machineType] as $machineData) {
              $allSubmittedNames[] = $machineData['name'];
            }
            $duplicatedNames = array_diff_assoc($allSubmittedNames, array_unique($allSubmittedNames));
          } else {
            $duplicatedNames = ["1.2.3.4"]; // Garbage to not crash the code below
          }
    ?>

    <h3><?php echo $machineTitle; ?></h3>

        <?php for ($i = 0; $i <= $machineNumber-1; $i++): ?>
            <fieldset style="background-color: #F8F8FF;">

                <?php
                    $machineID                     = $machineName . $i;

                    $nameTagLabelAttrFor          = $machineID . "_name";
                    $nameTagInputAttrValue        = ($formSubmitted && isset($servicesData[$machineType][$machineID]['name']))
                                                        ? htmlspecialchars($servicesData[$machineType][$machineID]['name'])
                                                        : '';
                    $nameTagInputAttrName         = $machineType . "[" . $machineID . "][name]";

                    $ifnumberTagLabelAttrFor      = $machineID . "_ifnumber";
                    $ifnumberSavedValue           = ($formSubmitted && isset($servicesData[$machineType][$machineID]['if_number']))
                                                        ? $servicesData[$machineType][$machineID]['if_number']
                                                        : null;
                    $ifnumberTagInputAttrName     = $machineType . "[" . $machineID . "][if_number]";

                ?>




                <legend><?php echo $machineID; ?></legend>

                <div style="display: table; width: 30%;">

                    <div style="display: table-row;">
                        <div style="display: table-cell; padding: 5px; vertical-align: middle; width: 20%;">
                            <label for="<?php echo $nameTagLabelAttrFor; ?>">Name:</label>
                        </div>
                        <div style="display: table-cell; padding: 5px; vertical-align: middle; width: 20%;">
                            <input type="text"
                                  value="<?php echo $nameTagInputAttrValue; ?>"
                                  id="<?php echo $nameTagLabelAttrFor; ?>"
                                  name="<?php echo $nameTagInputAttrName; ?>"
                                  pattern=".*\S.*"
                                  required>
                        </div>

                        <?php if ($formSubmitted): ?>

                        <div style="display: table-cell; padding: 5px; vertical-align: middle; width: 20%;">
                            <?php
                                if (!isset($servicesData[$machineType][$machineID]['name'])
                                    || !is_string($servicesData[$machineType][$machineID]['name'])
                                    || trim($servicesData[$machineType][$machineID]['name']) === '') {
                                  echo '<strong style="color:red;">EMPTY</strong>';
                                  $validForm = false;
                                } else if (in_array($servicesData[$machineType][$machineID]['name'], $duplicatedNames, true)) {
                                  echo '<strong style="color:chocolate;">DUP</strong>';
                                  $validForm = false;
                                } else {
                                  echo '<strong style="color:green;">OK</strong>';
                                }
                            ?>
                        </div>

                        <?php endif; ?>

                    </div>

                    <div style="display: table-row;">
                        <div style="display: table-cell; padding: 5px; vertical-align: middle; width: 20%;">
                            <label for="<?php echo $ifnumberTagLabelAttrFor; ?>">Interfaces:</label>
                        </div>
                        <div style="display: table-cell; padding: 5px; vertical-align: middle; width: 20%;">
                            <select id="<?php echo $ifnumberTagLabelAttrFor; ?>"
                                    name="<?php echo $ifnumberTagInputAttrName; ?>"
                                    required>

                                <?php for ($j = 1; $j <= $switchesNumber; $j++): ?>

                                    <?php $isSelected = ($formSubmitted && $ifnumberSavedValue !== null && $ifnumberSavedValue == $j) ? 'selected' : ''; ?>

                                    <option value="<?php echo $j; ?>" <?php echo $isSelected; ?>>
                                        <?php echo $j; ?>
                                    </option>

                                <?php endfor; ?>

                            </select>
                        </div>
                    </div>

                </div>
            </fieldset>
        <?php endfor; ?>

    <?php endforeach; ?>

        <div style="padding-top: 15px;">
            <button type="submit">Submit</button>
            <?php
                $servicesFileFound = $_SERVER['DOCUMENT_ROOT'] . '/labs/' . $labNameNormalized . '/services.json';
                if (file_exists($servicesFileFound)) {
                    echo "<a href=" . $_SERVER['PHP_SELF'] . "?laboratory=" . $_GET['laboratory'] . "&submitted" . ">(load saved configurations)" . "</a>";
                }
            ?>
        </div>
        <div style="padding-top: 10px;"/>
    </form>

    <?php if ($formSubmitted): ?>

        <h2>Interfaces loaded</h2>
        <p>To update its values, fill the form and submit it again.</p>

    <?php endif; ?>

    <div style="margin-top: 15px;">
        <a href="/setupnetworks.php<?php echo "?laboratory=" . $_GET['laboratory']; ?>">Previous (Edit Networks)</a>
        |
        <a href="/index.php">Home</a>
        <?php if ($queryStringSet && $validForm): ?>
            | <a href="/setupservices.php<?php echo $queryString; ?>">Next (Setup Services)</a>
        <?php elseif (!$validForm): ?>
            | <span style="color: gray; cursor: not-allowed;" title="One or more fields are not valid">Next (Setup Services)</span>
        <?php else: ?>
            | <span style="color: gray; cursor: not-allowed;" title="Submit services fist">Next (Setup Services)</span>
        <?php endif; ?>
    </div>

</body>
</html>
