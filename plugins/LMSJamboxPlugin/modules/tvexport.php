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

$direction = !empty($_GET['direction']) ? $_GET['direction'] : 'asc';
$order = !empty($_GET['order']) ? $_GET['order'] : 'cust_surname';

$layout['pagetitle'] = trans('Lista klientów');

$ppage = 25;
$list = $LMSTV->CustomerList();
if (empty($list)) {
    $list = array();
}

$all = ceil((count($list)/$ppage));
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
if ($page == -1) {
    $ppage = count($list);
}
if ($page == 0) {
    $page = 1;
}

orderBy($list, $order, $direction);

if ($page > 0 && $ppage > 0) {
    $list = array_values(array_slice($list, ($page - 1) * $ppage, $ppage));
}

$SMARTY->assign('order', $order);
$SMARTY->assign('direction', $direction);
$SMARTY->assign('list', $list);
$SMARTY->assign('page', $page);
$SMARTY->assign('all', $all);
$SMARTY->assignByRef('smsurl', $LMSTV->smsurl);

$SMARTY->display('tvcustomers.html');
