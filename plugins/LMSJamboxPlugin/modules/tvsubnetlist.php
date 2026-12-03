<?php

/*
 * Aplikacja IPTV versja 1.2
 * 2011 ITMSOFT
 * 1.2.1 23/08/2011 19:00:00

 *  Modyfikacja: Aplikacja IPTV versja 1.2
 *  2014 SGT
 *  1.2.1 23/08/2011 19:00:00
*/

$layout['pagetitle'] = trans('Lista podsieci:');

setlocale(LC_ALL, "pl");

function orderBy(&$data, $field, $dir)
{
    if (empty($data)) {
        return;
    }

    usort($data, function ($a, $b) use ($dir, $field) {
        $av = isset($a[$field]) ? (string) $a[$field] : '';
        $bv = isset($b[$field]) ? (string) $b[$field] : '';
        if ($dir == 'asc') {
            return strnatcmp(strtolower($av), strtolower($bv));
        } else {
            return strnatcmp(strtolower($bv), strtolower($av));
        }
    });
}

$direction = empty($_GET['direction']) ? 'asc' : $_GET['direction'];
$order = empty($_GET['order']) ? 'subnet_name' : $_GET['order'];

if (isset($_POST['subnet_id']) && isset($_POST['subnet_name1']) && isset($_POST['subnet_name2']) && ConfigHelper::checkPrivilege('jambox_full_access')) {
    try {
        $LMSTV->SubnetSplit($_POST['subnet_id'], $_POST['subnet_name1'], $_POST['subnet_name2']);
        $SESSION->redirect('?m=tvsubnetlist');
    } catch (Exception $e) {
        $SMARTY->assign('errormsg', $e->getMessage());
    }
}

$list = $LMSTV->SubnetList();

orderBy($list, $order, $direction);
$SMARTY->assign('order', $order);
$SMARTY->assign('direction', $direction);
$SMARTY->assignByRef('smsurl', $LMSTV->smsurl);

$SMARTY->assign('list', $list);
$SMARTY->display('tvsubnetlist.html');
