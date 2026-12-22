<?php

namespace App\Filament\Support;

use App\Models\User;
use Filament\Support\Colors\Color;

/**
 * Each staff role gets its own colour, so the admin can see at a glance which account is logged in:
 *   Admin = navy (the TrustBridge brand colour), Reviewer = violet (trust & safety), Finance = green (money).
 * Used by filament/theme.blade.php (accent for buttons, links, the active menu item), the logo tag and the dashboard subheading.
 * The colour is an accent only: no full-screen gradients.
 * Only looks change here; what each role may do is still decided by the Gates in AppServiceProvider.
 */
class RoleTheme
{
    public const THEMES = [
        User::ADMIN_SUPER => [
            'tag' => 'Admin',
            'job' => 'You can see and do everything.',
            'accent' => '#1B3570',
            'soft' => '#E4E9F4',
            'dark_soft' => '#1E3463',
            'palette' => '#1B3570', // a hex = palette built from that colour (navy has no Tailwind palette)
        ],
        User::ADMIN_REVIEWER => [
            'tag' => 'Reviewer',
            'job' => 'Check identities and keep scammers out.',
            'accent' => '#6D28D9',
            'soft' => '#EDE9FE',
            'dark_soft' => '#4C1D95',
            'palette' => 'Violet',
        ],
        User::ADMIN_FINANCE => [
            'tag' => 'Finance',
            'job' => 'Pay sellers and decide refunds.',
            'accent' => '#047857',
            'soft' => '#D1FAE5',
            'dark_soft' => '#064E3B',
            'palette' => 'Emerald',
        ],
    ];

    /** Theme for the logged-in staff member (login page / unknown role = Admin colours). */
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
        $name = self::current()['palette'];

        if (str_starts_with($name, '#')) {
            // buttons (600) = exactly the accent, hover (700) = the darkest shade
            $palette = array_replace(Color::hex($name), [600 => Color::convertToOklch($name), 700 => Color::hex($name)[950]]);
        } else {
            $palette = constant(Color::class.'::'.$name);
            $palette = array_replace($palette, [600 => $palette[700], 700 => $palette[800]]);
        }

        $css = '';
        foreach ($palette as $shade => $value) {
            $css .= "--primary-{$shade}: {$value}; ";
        }

        return $css;
    }
}
