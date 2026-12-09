<?php

/*
 * Aplikacja IPTV versja 1.2
 * 2011 ITMSOFT

 * Aplikacja IPTV versja 1.2
 * 2011 SGT
 * 1.2.1 23/08/2011 19:00:00
*/

$errormsg= null;

$jamboxFullAccess = ConfigHelper::checkPrivilege('jambox_full_access');
if (!$jamboxFullAccess && !ConfigHelper::checkPrivilege('jambox_read_only')) {
    return;
}

if (isset($_GET['oper'])) {
    $cust_number = $LMSTV->ExistsInLMS($customerid);

    if (empty($cust_number)) {
        $data = array();
        switch ($_GET['oper']) {
            case 'loadaccountlist':
                $data['list'] = $SMARTY->fetch('customertvjamboxaccountlist.html');
                $data['summary'] = $SMARTY->fetch('customertvjamboxaccountlistsummary.html');
                $data['pin-summary'] = $SMARTY->fetch('customertvjamboxaccountlistpinsummary.html');
                $data['forms'] = $SMARTY->fetch('customertvjamboxaccountlistforms.html');

                header('Content-Type: text/html');
                die(json_encode($data));

                break;

            case 'loadmessagelist':
                $data['list'] = $SMARTY->fetch('customertvmessagelist.html');
                $data['header'] = $SMARTY->fetch('customertvmessagelistheader.html');

                header('Content-Type: text/html');
                die(json_encode($data));

                break;
        }

        die;
    }

    switch ($_GET['oper']) {
        case 'loadaccountlist':
        case 'loadmessagelist':
            $cust_data              = $LMSTV->GetCustomer($customerid);

            $customertvjamboxaccounts   = $LMSTV->CustomerGetSubscriptions($customerid, $cust_number);
            if (!is_array($customertvjamboxaccounts)) {
                $customertvjamboxaccounts = array();
            }

            $subnetlist = array();
            $tvmessagelist = array();
            if (!empty($customertvjamboxaccounts)) {
                $subnetlist         = $LMSTV->SubnetList();
                if (!is_array($subnetlist)) {
                    $subnetlist = array();
                }
                $tvmessagelist      = $LMSTV->MessagesList($customerid, $cust_number);
                if (!is_array($tvmessagelist)) {
                    $tvmessagelist = array();
                }
            }
            $accblockednum          = 0;

            foreach ($customertvjamboxaccounts as $key => $acc) {
                if (!empty($acc['acc_closed'])) {
                    unset($customertvjamboxaccounts[$key]);
                    continue;
                }
                if (empty($acc['acc_active'])) {
                    $accblockednum++;
                }
            }
            $api_jobs = array();
            foreach ($customertvjamboxaccounts as $key => $acc) {
                $api_jobs['stb' . $key] = array(
                    'cache' => $LMSTV->tvCacheName('AccountGetSTB', $acc['account_id']),
                    'method' => 'accountGetSTB',
                    'params' => array((string) $acc['account_id']),
                    'tags' => array('customer' . $customerid),
                );
                $api_jobs['avail' . $key] = array(
                    'cache' => $LMSTV->tvCacheName('PackageGetAvail', $acc['account_id']),
                    'method' => 'packageGetAvail',
                    'params' => array($acc['account_id']),
                    'tags' => array('customer' . $customerid),
                );
                $subscriptions = (isset($acc['subscriptions']) && is_array($acc['subscriptions']))
                    ? $acc['subscriptions']
                    : array();
                foreach ($subscriptions as $keyp => $pkg) {
                    $api_jobs['up' . $key . '_' . $keyp] = array(
                        'cache' => $LMSTV->tvCacheName('GetPackagesForUpgrade', $pkg['subscription_id']),
                        'method' => 'getPackagesForUpgrade',
                        'params' => array((string) $pkg['subscription_id']),
                        'tags' => array('customer' . $customerid),
                    );
                    $api_jobs['ex' . $key . '_' . $keyp] = array(
                        'cache' => $LMSTV->tvCacheName('GetExtraPackagesForSubscription', $pkg['subscription_id']),
                        'method' => 'getExtraPackagesForSubscription',
                        'params' => array((string) $pkg['subscription_id']),
                        'tags' => array('customer' . $customerid),
                    );
                }
            }
            $prefetched = $LMSTV->fetchManyCached($api_jobs);

            foreach ($customertvjamboxaccounts as $key => $acc) {
                $stb_list = isset($prefetched['stb' . $key]) && is_array($prefetched['stb' . $key])
                    ? $prefetched['stb' . $key]
                    : array();
                foreach ($stb_list as $keys => $stb) {
                    if (!is_array($stb)) {
                        continue;
                    }
                    foreach ($subnetlist as $keysu => $subnet) {
                        if ($subnet['subnet_id'] == $stb['subnet_id']) {
                            $stb_list[$keys]['subnet_name'] = $subnet['subnet_name'];
                        }
                    }
                }
                $subscriptions = (isset($acc['subscriptions']) && is_array($acc['subscriptions']))
                    ? $acc['subscriptions']
                    : array();
                $customertvjamboxaccounts[$key]['subscriptions'] = $subscriptions;
                foreach ($subscriptions as $keyp => $pkg) {
                    $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_list'] = array();
                    $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_count'] = 0;
                    $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['pkg_base'] = (bool)preg_match('/pkg_base/', $pkg['pkg_class'] ?? '');
                    $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_max'] = preg_match('/pkg_base\s*\(\s*(\d+)\s*\)/', $pkg['pkg_class'] ?? '', $m)
                        ? (int) $m[1]
                        : 0;
                    $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_left'] = $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_max'];

                    $pkg_for_upgrade = isset($prefetched['up' . $key . '_' . $keyp]) ? $prefetched['up' . $key . '_' . $keyp] : array();
                    $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['pkg_for_upgrade'] = is_array($pkg_for_upgrade) ? $pkg_for_upgrade : array();
                    $pkg_extra = isset($prefetched['ex' . $key . '_' . $keyp]) ? $prefetched['ex' . $key . '_' . $keyp] : array();
                    $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['pkg_extra'] = is_array($pkg_extra) ? $pkg_extra : array();

                    foreach ($stb_list as $keys => $stb) {
                        if (!is_array($stb)) {
                            continue;
                        }
                        if ($stb['cust_order_id'] == $pkg['cust_order_id']) {
                            $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_list'][] = $stb;
                            $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_count']++;
                            $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_left']--;
                        }
                    }
                }
                $can_add = isset($prefetched['avail' . $key]) ? $prefetched['avail' . $key] : array();
                $customertvjamboxaccounts[$key]['can_add_package_list'] = is_array($can_add) ? $can_add : array();
            }

            if (empty($tocheck) || !is_array($tocheck)) {
                $tocheck = array();
            }
            if (!isset($toopen)) {
                $toopen = null;
            }
            $SMARTY->assignByRef('cust_data', $cust_data);
            $SMARTY->assignByRef('customertvjamboxaccounts', $customertvjamboxaccounts);
            $SMARTY->assignByRef('accblockednum', $accblockednum);
            $SMARTY->assignByRef('subnetlist', $subnetlist);
            $SMARTY->assignByRef('tocheck', $tocheck);
            $SMARTY->assignByRef('tvmessagelist', $tvmessagelist);
            $SMARTY->assignByRef('toopen', $toopen);
            $SMARTY->assignByRef('smsurl', $LMSTV->smsurl);
            $SMARTY->assignByRef('todaydate', (Date("Y/m/d")));
            $SMARTY->assignByRef('errormsg', $errormsg);

            $customertvjamboxaccountscount = !empty($customertvjamboxaccounts) ? count($customertvjamboxaccounts) : '?';
            $SMARTY->assignByRef('customertvjamboxaccountscount', $customertvjamboxaccountscount);

            $data = array();
            if ($_GET['oper'] == 'loadaccountlist') {
                $data['list'] = $SMARTY->fetch('customertvjamboxaccountlist.html');
                $data['summary'] = $SMARTY->fetch('customertvjamboxaccountlistsummary.html');
                $data['pin-summary'] = $SMARTY->fetch('customertvjamboxaccountlistpinsummary.html');
                $data['forms'] = $SMARTY->fetch('customertvjamboxaccountlistforms.html');
            } elseif ($_GET['oper'] == 'loadmessagelist') {
                $data['list'] = $SMARTY->fetch('customertvmessagelist.html');
                $data['header'] = $SMARTY->fetch('customertvmessagelistheader.html');
            }

            header('Content-Type: text/html');
            die(json_encode($data));

            break;

        case 'loadsubnetlist':
            $subnetlist = $LMSTV->SubnetList();

            header('Content-Type: text/html');

            $SMARTY->assign('subnetlist', $subnetlist);
            $SMARTY->assign('subnetname', $_POST['subnetname']);
            die($SMARTY->fetch('customertvjamboxsubnetlist.html'));

            break;

        case 'subnetchange':
            header('Content-Type: application/json');
            if (!$jamboxFullAccess || !LMSJamboxPlugin::validateCsrfToken()) {
                die(json_encode(['error' => trans('Brak uprawnień')]));
            }

            $subnetid = intval($_POST['subnetid']);
            if (empty($subnetid)) {
                die(json_encode(array(
                    'error' => 'Nie podano ID podsieci!',
                )));
            }

            $mac = $_POST['mac'];
            if (empty($mac)) {
                die(json_encode(array(
                    'error' => 'Nie podano MAC urządzenia STB!',
                )));
            }

            try {
                $LMSTV->StbChangeSubnet($customerid, $mac, $subnetid);

                die('[]');
            } catch (Exception $e) {
                die(json_encode(array(
                    'error' => $e->getMessage(),
                )));
            }

            break;
    }
}

if (!$jamboxFullAccess) {
    $SMARTY->assignByRef('errormsg', $errormsg);
    return;
}

if (!LMSJamboxPlugin::validateCsrfToken()) {
    $writeParams = [
        'account_del', 'account_lock', 'account_unlock', 'activate', 'unlink', 'meldinger_delete_all',
        'meldinger_delete', 'tvexport', 'linkstb', 'pkglist', 'cust_master_pin', 'edit_account', 'add_account',
        'formupgradepackage', 'formaddextrapackage', 'subscription_terminate',
    ];
    if (array_intersect_key($_GET + $_POST, array_flip($writeParams))) {
        $errormsg = 'Nieprawidłowy token CSRF.';
    }
    $SMARTY->assignByRef('errormsg', $errormsg);
    return;
}

try {
    //wydawanie stb
    if (!empty($_POST['linkstb']) && $_POST['account_id'] && $_POST['subnet_id'] && $_POST['cust_order_id']) {
        try {
            $res = $LMSTV->StbLink($customerid, $_POST['account_id'], $_POST['linkstb'], $_POST['subnet_id'], $_POST['cust_order_id']);
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }

    // dodawanie pakietow
    if (!empty($_POST['pkglist']) && !empty($_POST['pkglistdate']) && !empty($_POST['account_id'])) {
        $pkglist = array();
        try {
            foreach ($_POST['pkglist'] as $key => $pkg) {
                $pkglist[] = $key;
            }
            if (!(int)($_POST['acttype'] ?? 0)) {
                $res = (int)$LMSTV->PackagesAdd($customerid, $_POST['account_id'], $pkglist, $_POST['pkglistdate']);
            } else {
                $res = (int)$LMSTV->PackagesEntitle($customerid, $_POST['account_id'], $pkglist, $_POST['pkglistdate']);
            }
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
            $tocheck = $pkglist;
            $toopen = 'tv-add-packages'.$_POST['account_id'];
        }
    }

    // zmiana pinów (PIN "0" jest poprawny — nie używaj empty()/truthiness)
    if (isset($_POST['cust_master_pin'], $_POST['cust_vod_pin'])
        && $_POST['cust_master_pin'] !== ''
        && $_POST['cust_vod_pin'] !== ''
    ) {
        try {
            $LMSTV->UpdatePin($customerid, $_POST['cust_master_pin'], $_POST['cust_vod_pin']);
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }

    if (!empty($_POST['edit_account'])) {
        try {
            $res = (int)$LMSTV->AccountEdit($customerid, $_POST['account_id'], array(
            'cust_i_city'       => $_POST['cust_i_city'],
            'cust_i_street'     => $_POST['cust_i_street'],
            'cust_i_home_nr'    => $_POST['cust_i_home_nr'],
            'cust_i_flat'       => $_POST['cust_i_flat'],
            'cust_i_postal_code'=> $_POST['cust_i_postal_code'],
            ));
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }

    if (!empty($_POST['add_account'])) {
        try {
            $res = (int)$LMSTV->AccountAdd($_POST['cust_number'], $customerid, array(
            'cust_i_city'       => $_POST['cust_i_city'],
            'cust_i_street'     => $_POST['cust_i_street'],
            'cust_i_home_nr'    => $_POST['cust_i_home_nr'],
            'cust_i_flat'       => $_POST['cust_i_flat'],
            'cust_i_postal_code'=> $_POST['cust_i_postal_code'],
            ));
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }


    /** Upgrade pakietu **/
    if (!empty($_POST['formupgradepackage'])) {
        try {
            $res = $LMSTV->PackageUpgrade($customerid, $_POST['subscription_id'], $_POST['new_package_id'], $_POST['new_package_date']);

            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }

    /** Wydawanie pakietu prezentu po przedłużeniu umowy **/
    if (!empty($_POST['formaddextrapackage'])) {
        try {
            $res = $LMSTV->AddExtraPackageForSubscription($customerid, $_POST['subscription_id'], $_POST['extra_package_id']);

            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }


    if (!empty($_GET['account_del'])) {
        try {
            $res = (int)$LMSTV->AccountDel($customerid, $_GET['account_del']);
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }



    if (!empty($_POST['subscription_terminate'])) {
        try {
            $res = (int)$LMSTV->SubscriptionTerminate($customerid, $_POST['account_id'], $_POST['subscription_terminate'], $_POST['term_date'], $_POST['term_fee'], $_POST['term_desc']);
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }

    if (!empty($_GET['unlink']) && $_GET['account_id']) {
        try {
            $res = (int)$LMSTV->StbUnlink($customerid, $_GET['account_id'], $_GET['unlink']);
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }

    if (!empty($_GET['account_lock'])) {
        try {
            $res = (int)$LMSTV->AccountLock($customerid, $_GET['account_lock']);
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }

    if (!empty($_GET['account_unlock'])) {
        try {
            $res = (int)$LMSTV->AccountUnlock($customerid, $_GET['account_unlock']);
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }

    if (!empty($_GET['account_id']) && $_GET['activate']) {
        try {
            $res = (int)$LMSTV->SubscriptionActivate($customerid, $_GET['account_id'], $_GET['activate']);
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }

    if (!empty($_GET['meldinger_delete_all'])) {
        try {
            $res = (int)$LMSTV->MeldingerDel(null, $_GET['meldinger_delete_all']);
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }

    if (!empty($_GET['meldinger_delete'])) {
        try {
            $res = (int)$LMSTV->MeldingerDel(array($_GET['meldinger_delete']));
            $SESSION->redirect('?m=customerinfo&id='.$customerid);
        } catch (Exception $e) {
            $errormsg = $e->getMessage();
        }
    }

    if (!isset($customerid)) {
        $customerid=$hook_data['nodeinfo']['ownerid'];
    }


    if (!empty($_GET['tvexport']) && $_GET['id']) {
        $LMSTV->CustomerExport($customerid);
        $SESSION->redirect('?m=customerinfo&id='.$customerid);
    }
} catch (Exception $e) {
    $errormsg = "Wystąpił błąd. " . $e->getMessage();
}

$SMARTY->assignByRef('errormsg', $errormsg);
