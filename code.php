<?php

// --- FONCTIONS UTILITAIRES ---
function readInts() {
    $line = trim(fgets(STDIN));
    if ($line === "") return [];
    return array_map('intval', preg_split('/\s+/', $line));
}

function dist2($ax, $ay, $bx, $by) {
    return ($ax - $bx)**2 + ($ay - $by)**2;
}

function getBestSiteId($sites, $myCoords, $filterFunc) {
    $bestId = -1;
    $minDist = PHP_INT_MAX;
    foreach ($sites as $id => $site) {
        $d = dist2($myCoords['x'], $myCoords['y'], $site['x'], $site['y']);
        if ($filterFunc($id, $site, $d)) {
            if ($d < $minDist) {
                $minDist = $d;
                $bestId = $id;
            }
        }
    }
    return $bestId;
}

// --- INITIALISATION ---
$line1 = fgets(STDIN);
if ($line1 === false) exit;
$numSites = intval(trim($line1));

$sitesStatic = []; 
for ($i = 0; $i < $numSites; $i++) {
    $data = readInts();
    if (count($data) < 4) continue;
    [$siteId, $x, $y, $r] = $data;
    $sitesStatic[$siteId] = ['x' => $x, 'y' => $y, 'r' => $r];
}

// --- BOUCLE DE JEU ---
while (true) {
    $line = fgets(STDIN);
    if ($line === false) break;
    $data = array_map('intval', preg_split('/\s+/', trim($line)));
    if (count($data) < 2) continue;
    [$gold, $touchedSite] = $data;

    // 1. ANALYSE SITES
    $sitesState = [];
    $myMines = 0;
    $myBarracksKnight = [];
    $myBarracksGiant = [];
    $myTowers = [];
    $enemyTowers = 0;

    for ($i = 0; $i < $numSites; $i++) {
        $sData = readInts();
        [$siteId, $ignore1, $ignore2, $structureType, $owner, $param1, $param2] = $sData;
        
        $sitesState[$siteId] = array_merge($sitesStatic[$siteId], [
            'type' => $structureType, 
            'owner' => $owner,        
            'param1' => $param1,
            'param2' => $param2       
        ]);

        if ($owner == 0) {
            if ($structureType == 0) $myMines++;
            if ($structureType == 1) $myTowers[] = $siteId;
            if ($structureType == 2 && $param2 == 0) $myBarracksKnight[] = $siteId;
            if ($structureType == 2 && $param2 == 2) $myBarracksGiant[] = $siteId;
        }
        if ($owner == 1 && $structureType == 1) $enemyTowers++;
    }

    // 2. ANALYSE UNITÉS
    $uData = readInts();
    $numUnits = (count($uData) > 0) ? $uData[0] : 0;
    
    $myQueen = ['x' => 0, 'y' => 0, 'hp' => 100]; 
    $enemyKnights = []; 

    for ($i = 0; $i < $numUnits; $i++) {
        [$x, $y, $owner, $unitType, $health] = readInts();
        if ($unitType == -1 && $owner == 0) {
            $myQueen = ['x' => $x, 'y' => $y, 'hp' => $health];
        }
        if ($owner == 1 && $unitType == 0) {
            $enemyKnights[] = ['x' => $x, 'y' => $y];
        }
    }

    // --- LOGIQUE REINE ---
    $action = "WAIT";
    
    // Paramètres Stratégiques
    $targetMines = 3;
    $targetTowers = 3; 
    $targetBarracks = 4; // ON AUGMENTE LA CAPACITÉ DE PROD

    // --- 0. LA FUITE (KITING) ---
    $nearestEnemyDist = PHP_INT_MAX;
    $dangerUnit = null;
    foreach ($enemyKnights as $ek) {
        $d = dist2($myQueen['x'], $myQueen['y'], $ek['x'], $ek['y']);
        if ($d < $nearestEnemyDist) {
            $nearestEnemyDist = $d; $dangerUnit = $ek;
        }
    }

    $isSafeNearTower = false;
    if ($touchedSite != -1) {
        $st = $sitesState[$touchedSite];
        if ($st['type'] == 1 && $st['owner'] == 0) $isSafeNearTower = true;
    }

    // On fuit si ennemi < 300 unités et qu'on n'est pas safe
    if ($dangerUnit && $nearestEnemyDist < 90000 && !$isSafeNearTower) {
        $dx = $myQueen['x'] - $dangerUnit['x'];
        $dy = $myQueen['y'] - $dangerUnit['y'];
        $destX = intval($myQueen['x'] + $dx);
        $destY = intval($myQueen['y'] + $dy);
        $action = "MOVE $destX $destY";
    }

    // --- CONSTRUCTION ---
    if (strpos($action, "MOVE") === false) {

        // 1. SURVIE CRITIQUE
        if ($myQueen['hp'] < 40 || count($myTowers) < 2) { // Priorité aux 2 premières tours
            $target = getBestSiteId($sitesState, $myQueen, function($id, $s, $d) {
                return $s['type'] == 1 && $s['owner'] == 0 && $s['param1'] < 700;
            });
            if ($target == -1) {
                $target = getBestSiteId($sitesState, $myQueen, function($id, $s, $d) { return $s['type'] == -1; });
                if ($target != -1) $action = "BUILD $target TOWER";
            } else {
                $action = "BUILD $target TOWER";
            }
        }

        // 2. BASE MILITAIRE (Première caserne)
        if ($action == "WAIT" && count($myBarracksKnight) == 0) {
            $target = getBestSiteId($sitesState, $myQueen, function($id, $s, $d) { return $s['type'] == -1; });
            if ($target != -1) $action = "BUILD $target BARRACKS-KNIGHT";
        }

        // 3. ÉCONOMIE (Mines)
        if ($action == "WAIT" && $myMines < $targetMines) {
            $target = getBestSiteId($sitesState, $myQueen, function($id, $s, $d) {
                return ($s['type'] == -1) || ($s['type'] == 0 && $s['owner'] == 0 && $s['param1'] < 5);
            });
            if ($target != -1) $action = "BUILD $target MINE";
        }

        // 4. EXPANSION MILITAIRE MASSIVE
        // Si on a moins de 4 casernes, on en construit, surtout si on a de l'or en trop
        if ($action == "WAIT" && count($myBarracksKnight) < $targetBarracks) {
             $target = getBestSiteId($sitesState, $myQueen, function($id, $s, $d) { return $s['type'] == -1; });
             if ($target != -1) $action = "BUILD $target BARRACKS-KNIGHT";
        }

        // 5. GÉANTS (Support)
        if ($action == "WAIT" && $enemyTowers > 1 && count($myBarracksGiant) == 0) {
            $target = getBestSiteId($sitesState, $myQueen, function($id, $s, $d) { return $s['type'] == -1; });
            if ($target != -1) $action = "BUILD $target BARRACKS-GIANT";
        }

        // 6. OCCUPATION
        if ($action == "WAIT") {
            $target = getBestSiteId($sitesState, $myQueen, function($id, $s, $d) {
                // On privilégie l'upgrade de mine pour avoir + d'or pour + d'armée
                if ($s['type'] == 0 && $s['owner'] == 0 && $s['param1'] < 5) return true;
                if ($s['type'] == -1) return true;
                return false;
            });
            
            if ($target != -1) {
                if ($sitesState[$target]['type'] == 0) $action = "BUILD $target MINE";
                else $action = "BUILD $target TOWER"; // Défense par défaut
            }
        }
    }

    echo "$action\n";

    // --- ENTRAÎNEMENT AGRESSIF ---
    $trainIds = [];
    
    // Géants : Seulement si vraiment nécessaire (économise l'or pour les chevaliers)
    if ($enemyTowers > 2 && count($myBarracksGiant) > 0) {
        foreach ($myBarracksGiant as $bid) {
            if ($gold >= 140 && $sitesState[$bid]['param1'] == 0) {
                $trainIds[] = $bid; $gold -= 140;
            }
        }
    }

    // CHEVALIERS : PRIORITÉ ABSOLUE
    // On veut envoyer tout ce qu'on peut
    foreach ($myBarracksKnight as $bid) {
        if ($gold >= 80 && $sitesState[$bid]['param1'] == 0) {
            $trainIds[] = $bid; $gold -= 80;
        }
    }

    echo trim("TRAIN " . implode(' ', $trainIds)) . "\n";
}
?>