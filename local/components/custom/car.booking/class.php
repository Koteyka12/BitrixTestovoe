<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Iblock\ElementTable;
use Bitrix\Highloadblock\HighloadBlockTable;

class CarBookingComponent extends CBitrixComponent
{
    private $userId;
    private $dateFrom;
    private $dateTo;
    
    private function checkModules()
    {
        if (!Loader::includeModule('iblock')) {
            throw new \Exception('Модуль iblock не установлен');
        }
        
        if (!Loader::includeModule('highloadblock')) {
            throw new \Exception('Модуль highloadblock не установлен');
        }
        
        return true;
    }
    
    private function getRequestParams()
    {
        global $USER;
        
        $request = Application::getInstance()->getContext()->getRequest();
        
        $this->userId = $USER->GetID();
        if (!$this->userId) {
            throw new \Exception('Пользователь не авторизован');
        }
        
        $dateFromStr = $request->get('date_from');
        $dateToStr = $request->get('date_to');
        
        if (!$dateFromStr || !$dateToStr) {
            throw new \Exception('Не указаны параметры date_from и date_to');
        }
        
        try {
            $this->dateFrom = new \DateTime($dateFromStr);
            $this->dateTo = new \DateTime($dateToStr);
        } catch (\Exception $e) {
            $this->dateFrom = $dateFromStr;
            $this->dateTo = $dateToStr;
            
            $phpDateFrom = \DateTime::createFromFormat('Y-m-d H:i:s', $dateFromStr);
            $phpDateTo = \DateTime::createFromFormat('Y-m-d H:i:s', $dateToStr);
            
            if (!$phpDateFrom || !$phpDateTo) {
                throw new \Exception('Некорректный формат даты. Используйте: YYYY-MM-DD HH:MM:SS');
            }
            
            if ($phpDateFrom >= $phpDateTo) {
                throw new \Exception('Дата начала должна быть меньше даты окончания');
            }
            
            return true;
        }
        
        if ($this->dateFrom >= $this->dateTo) {
            throw new \Exception('Дата начала должна быть меньше даты окончания');
        }
        
        return true;
    }
    
    private function getUserPosition()
    {
        $rsUser = CUser::GetByID($this->userId);
        $arUser = $rsUser->Fetch();
        
        if (!$arUser || !$arUser['UF_POSITION']) {
            return null;
        }
        
        return $arUser['UF_POSITION'];
    }
    
    private function getAllowedCategories($positionId)
    {
        $arPosition = CIBlockElement::GetByID($positionId)->GetNextElement();
        if (!$arPosition) {
            return [];
        }
        
        $arFields = $arPosition->GetFields();
        $arProps = $arPosition->GetProperties();
        
        if (!isset($arProps['ALLOWED_CATEGORIES']['VALUE'])) {
            return [];
        }
        
        $categories = $arProps['ALLOWED_CATEGORIES']['VALUE'];
        return is_array($categories) ? $categories : [$categories];
    }
    
    private function getBookedCarIds()
    {
        $hlblockName = $this->arParams['HLBLOCK_NAME_BOOKINGS'];
        
        $hlblock = HighloadBlockTable::getList([
            'filter' => ['=NAME' => $hlblockName]
        ])->fetch();
        
        if (!$hlblock) {
            return [];
        }
        
        $entity = HighloadBlockTable::compileEntity($hlblock);
        $entityDataClass = $entity->getDataClass();
        
        $dateFromStr = is_object($this->dateFrom) ? $this->dateFrom->format('Y-m-d H:i:s') : $this->dateFrom;
        $dateToStr = is_object($this->dateTo) ? $this->dateTo->format('Y-m-d H:i:s') : $this->dateTo;
        
        $result = $entityDataClass::getList([
            'select' => ['UF_CAR_ID'],
            'filter' => [
                'UF_STATUS' => 'active',
                '<UF_DATE_FROM' => $dateToStr,
                '>UF_DATE_TO' => $dateFromStr,
            ],
        ]);
        
        $bookedCarIds = [];
        while ($booking = $result->fetch()) {
            $bookedCarIds[] = $booking['UF_CAR_ID'];
        }
        
        return array_unique($bookedCarIds);
    }
    
    private function getAvailableCars($allowedCategories, $bookedCarIds)
    {
        $iblockId = $this->arParams['IBLOCK_ID_CARS'];
        $driverIblockId = $this->arParams['IBLOCK_ID_DRIVERS'];
        
        $filter = [
            'IBLOCK_ID' => $iblockId,
            'ACTIVE' => 'Y',
        ];
        
        if (!empty($allowedCategories)) {
            $filter['PROPERTY_COMFORT_CATEGORY'] = $allowedCategories;
        }
        
        if (!empty($bookedCarIds)) {
            $filter['!ID'] = $bookedCarIds;
        }
        
        $arSelect = [
            'ID',
            'NAME',
            'PROPERTY_COMFORT_CATEGORY',
            'PROPERTY_DRIVER',
            'PROPERTY_REG_NUMBER',
        ];
        
        $rsElements = CIBlockElement::GetList(
            ['NAME' => 'ASC'],
            $filter,
            false,
            false,
            $arSelect
        );
        
        $cars = [];
        while ($arElement = $rsElements->GetNext()) {
            $driverId = $arElement['PROPERTY_DRIVER_VALUE'];
            $driverInfo = null;
            
            if ($driverId) {
                $rsDriver = CIBlockElement::GetList(
                    [],
                    ['IBLOCK_ID' => $driverIblockId, 'ID' => $driverId],
                    false,
                    false,
                    ['ID', 'NAME', 'PROPERTY_PHONE']
                );
                
                if ($arDriver = $rsDriver->GetNext()) {
                    $driverInfo = [
                        'ID' => $arDriver['ID'],
                        'NAME' => $arDriver['NAME'],
                        'PHONE' => $arDriver['PROPERTY_PHONE_VALUE'],
                    ];
                }
            }
            
            $cars[] = [
                'ID' => $arElement['ID'],
                'MODEL' => $arElement['NAME'],
                'COMFORT_CATEGORY' => $arElement['PROPERTY_COMFORT_CATEGORY_VALUE'],
                'REG_NUMBER' => $arElement['PROPERTY_REG_NUMBER_VALUE'],
                'DRIVER' => $driverInfo,
            ];
        }
        return $cars;
    }
    
    public function executeComponent()
    {
        try {
            $this->checkModules();
            $this->getRequestParams();
            
            $positionId = $this->getUserPosition();
            if (!$positionId) {
                throw new \Exception('У пользователя не указана должность');
            }
            
            $allowedCategories = $this->getAllowedCategories($positionId);
            if (empty($allowedCategories)) {
                throw new \Exception('Для вашей должности не настроены доступные категории автомобилей');
            }
            
            $bookedCarIds = $this->getBookedCarIds();
            $availableCars = $this->getAvailableCars($allowedCategories, $bookedCarIds);
            
            $dateFromFormatted = is_object($this->dateFrom) ? $this->dateFrom->format('d.m.Y H:i') : date('d.m.Y H:i', strtotime($this->dateFrom));
            $dateToFormatted = is_object($this->dateTo) ? $this->dateTo->format('d.m.Y H:i') : date('d.m.Y H:i', strtotime($this->dateTo));
            
            $this->arResult = [
                'CARS' => $availableCars,
                'DATE_FROM' => $dateFromFormatted,
                'DATE_TO' => $dateToFormatted,
                'TOTAL_COUNT' => count($availableCars),
            ];
            
            $this->includeComponentTemplate();
            
        } catch (\Exception $e) {
            $this->arResult = [
                'ERROR' => $e->getMessage(),
            ];
            $this->includeComponentTemplate();
        }
    }
}
