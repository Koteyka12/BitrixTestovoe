<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;

Loader::includeModule('iblock');

$arComponentParameters = [
    "GROUPS" => [],
    "PARAMETERS" => [
        "IBLOCK_ID_CARS" => [
            "PARENT" => "BASE",
            "NAME" => "ID инфоблока автомобилей",
            "TYPE" => "STRING",
            "DEFAULT" => "",
        ],
        "IBLOCK_ID_DRIVERS" => [
            "PARENT" => "BASE",
            "NAME" => "ID инфоблока водителей",
            "TYPE" => "STRING",
            "DEFAULT" => "",
        ],
        "IBLOCK_ID_POSITIONS" => [
            "PARENT" => "BASE",
            "NAME" => "ID инфоблока должностей",
            "TYPE" => "STRING",
            "DEFAULT" => "",
        ],
        "HLBLOCK_NAME_BOOKINGS" => [
            "PARENT" => "BASE",
            "NAME" => "Название хайлоадблока бронирований",
            "TYPE" => "STRING",
            "DEFAULT" => "CarBookings",
        ],
        "CACHE_TIME" => ["DEFAULT" => 3600],
    ],
];
