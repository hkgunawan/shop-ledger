<?php

namespace App\Enums;

/**
 * Everything a signed-in user can be allowed to do. Each ability is a Gate
 * of the same name (see AppServiceProvider), so routes and Livewire actions
 * check `can:sell`, `can:buy`, and so on.
 */
enum Ability: string
{
    case ManageCatalog = 'manage-catalog';
    case ManageUsers = 'manage-users';
    case Sell = 'sell';
    case Buy = 'buy';
    case VoidTransactions = 'void-transactions';
    case WriteOff = 'write-off';
    case AdjustStock = 'adjust-stock';
    case ManageCash = 'manage-cash';
    case ViewCashBook = 'view-cash-book';
    case ViewReports = 'view-reports';
    case ManageSettings = 'manage-settings';
}
