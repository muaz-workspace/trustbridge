<?php

namespace App\Filament\Support;

use App\Models\User;
use Filament\Support\Colors\Color;

/**
 * Each staff role gets its own colour, so the admin can see at a glance which account is logged in:
 *   Super admin = navy/blue (the app's own colours), Reviewer = violet (trust & safety), Finance = green (money).
 * Used by filament/theme.blade.php (gradient + buttons), the logo tag and the dashboard header.
 * Only looks change here; what each role may do is still decided by the Gates in AppServiceProvider.
 */
class RoleTheme
{
    public const THEMES = [
        User::ADMIN_SUPER => [
            'tag' => 'Super admin',
            'icon' => 'heroicon-s-shield-check',
            'job' => 'You can see and do everything.',
            'grad' => 'linear-gradient(135deg, #0B1F4B 0%, #1D4ED8 55%, #0B8FB3 100%)',
            'accent' => '#1D4ED8',
            'soft' => '#DCE6FF',
            'dark_soft' => '#1E3A8A',
            'glow' => '29, 78, 216',
            'palette' => 'Blue',
        ],
        User::ADMIN_REVIEWER => [
            'tag' => 'Reviewer',
            'icon' => 'heroicon-s-finger-print',
            'job' => 'Check identities and keep scammers out.',
            'grad' => 'linear-gradient(135deg, #2E1065 0%, #6D28D9 55%, #A855F7 100%)',
            'accent' => '#6D28D9',
            'soft' => '#EDE9FE',
            'dark_soft' => '#4C1D95',
            'glow' => '109, 40, 217',
            'palette' => 'Violet',
        ],
        User::ADMIN_FINANCE => [
            'tag' => 'Finance',
            'icon' => 'heroicon-s-banknotes',
            'job' => 'Pay sellers and decide refunds.',
            'grad' => 'linear-gradient(135deg, #022C22 0%, #047857 55%, #0D9488 100%)',
            'accent' => '#047857',
            'soft' => '#D1FAE5',
            'dark_soft' => '#064E3B',
            'glow' => '4, 120, 87',
            'palette' => 'Emerald',
        ],
    ];

    /** Theme for the logged-in staff member (login page / unknown role = Super admin colours). */
    public static function current(): array
    {
        $role = auth()->user()?->admin_role;

        return self::THEMES[$role] ?? self::THEMES[User::ADMIN_SUPER] + ['tag' => 'Admin'];
    }

    public static function role(): string
    {
        $role = auth()->user()?->admin_role;

        return isset(self::THEMES[$role]) ? $role : 'none';
    }

    /**
     * Filament's "primary" colour (buttons, links, tabs, toggles) as CSS variables.
     * Same rule as AdminPanelProvider: the button shade (600) is one step darker for contrast.
     */
    public static function primaryCssVariables(): string
    {
        $palette = constant(Color::class.'::'.self::current()['palette']);
        $palette = array_replace($palette, [600 => $palette[700], 700 => $palette[800]]);

        $css = '';
        foreach ($palette as $shade => $value) {
            $css .= "--primary-{$shade}: {$value}; ";
        }

        return $css;
    }
}
