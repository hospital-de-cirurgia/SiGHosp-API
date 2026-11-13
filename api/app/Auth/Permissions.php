<?php

namespace App\Auth;

final class Permissions
{
    public const FORMULARIOS_FORMS_VIEW = 'formularios.forms.view';

    public const FORMULARIOS_FORMS_MANAGE = 'formularios.forms.manage';

    public const FORMULARIOS_EVALUATIONS_VIEW = 'formularios.evaluations.view';

    public const FORMULARIOS_EVALUATIONS_MANAGE = 'formularios.evaluations.manage';

    public const FORMULARIOS_SECTORS_MANAGE = 'formularios.sectors.manage';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::FORMULARIOS_FORMS_VIEW,
            self::FORMULARIOS_FORMS_MANAGE,
            self::FORMULARIOS_EVALUATIONS_VIEW,
            self::FORMULARIOS_EVALUATIONS_MANAGE,
            self::FORMULARIOS_SECTORS_MANAGE,
        ];
    }
}
