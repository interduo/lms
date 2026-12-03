<?php

/*
 * Aplikacja IPTV versja 1.2
 * 2011 ITMSOFT
 * 1.2.1 23/08/2011 19:00:00

 *  Modyfikacja: Aplikacja IPTV versja 1.2
 *  2014 SGT
 *  1.2.1 23/08/2011 19:00:00
*/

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

$direction  = empty($_GET['direction']) ? 'asc' : $_GET['direction'];
$order = empty($_GET['order']) ? 'id' : $_GET['order'];
if ($direction == '') {
    $direction = 'desc';
}


$layout['pagetitle'] = trans('Lista wysłanych wiadomości');

if (!empty($_GET['meldinger_delete_all']) && ConfigHelper::checkPrivilege('jambox_full_access')) {
    try {
        $list = $LMSTV->CustomerList();
        if (!empty($list)) {
            foreach ($list as $l) {
                $lms_customerid = $LMSTV->GetCustomerByCustNumber($l['cust_number']);
                if ($lms_customerid) {
                    $LMSTV->MeldingerDel(null, $lms_customerid);
                } else {
                    $LMSTV->MeldingerDel(null, null, $l['cust_number']);
                }
            }
        }
        $SESSION->redirect('?m=tvmessages');
    } catch (Exception $e) {
        $errormsg = $e->getMessage();
    }
}

if (!empty($_GET['meldinger_delete']) && ConfigHelper::checkPrivilege('jambox_full_access')) {
    try {
        $res = (int)$LMSTV->MeldingerDel(array($_GET['meldinger_delete']));
        $SESSION->redirect('?m=tvmessages');
    } catch (Exception $e) {
        $errormsg = $e->getMessage();
    }
}

$ppage = 25;
$list = $LMSTV->MessagesList();
if (empty($list)) {
    $list = array();
}

$all = ceil((count($list)/$ppage));
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
foreach ($list as $key => $l) {
    $list[$key]['customerid'] = $LMSTV->GetCustomerByCustNumber($l['cust_number']);
}
orderBy($list, $order, $direction);

if ($page > 0) {
    $list = array_values(array_slice($list, ($page - 1) * $ppage, $ppage));
}

$SMARTY->assign('order', $order);
$SMARTY->assign('direction', $direction);
$SMARTY->assign('list', $list);
$SMARTY->assign('page', $page);
$SMARTY->assign('all', $all);
$SMARTY->assignByRef('smsurl', $LMSTV->smsurl);

$SMARTY->display('tvmessages.html');
