<?php

if (!isset($routes)) {
    $routes = \Config\Services::routes(true);
}

$routes->group('purbalingga', ['namespace' => 'Purbalingga\Controllers'], function ($subroutes) {
    $subroutes->get('', 'Purbalingga::index');
    $subroutes->get('index', 'Purbalingga::index');

    // JSON API terintegrasi langsung dengan tabel fisik INLISLite (MySQL)
    $subroutes->get('api/bootstrap', 'Purbalingga::apiBootstrap');
    $subroutes->post('api/seed-demo', 'Purbalingga::apiSeedDemo');
    $subroutes->post('api/register', 'Purbalingga::apiRegister');
    $subroutes->post('api/activate-member', 'Purbalingga::apiActivateMember');
    $subroutes->post('api/loan', 'Purbalingga::apiLoan');
    $subroutes->post('api/extend', 'Purbalingga::apiExtend');
    $subroutes->post('api/return', 'Purbalingga::apiReturn');
    $subroutes->post('api/mark-overdue', 'Purbalingga::apiMarkOverdue');
    $subroutes->post('api/offline-sync', 'Purbalingga::apiOfflineSync');
});
