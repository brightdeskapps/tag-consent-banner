<?php

declare(strict_types=1);

namespace brightdesk\tagconsentbanner;

use craft\base\Model;

final class Settings extends Model
{
    public const CATEGORIES = ['analytics', 'marketing', 'preferences'];
    public const COPY = [
        'title' => 'Your cookie choices',
        'message' => 'We use necessary cookies to run this site. You can choose whether to allow cookies for analytics, marketing, and preferences.',
        'dialog' => 'Cookie settings',
        'accept' => 'Accept all',
        'reject' => 'Reject optional',
        'manage' => 'Choose categories',
        'save' => 'Save my choices',
        'change' => 'Change cookie settings',
        'cancel' => 'Cancel',
        'necessaryLabel' => 'Necessary',
        'necessaryDescription' => 'Support essential site features. Always on.',
        'analyticsLabel' => 'Analytics',
        'analyticsDescription' => 'Help us understand how people use the site.',
        'marketingLabel' => 'Marketing',
        'marketingDescription' => 'Measure advertising and personalize ads.',
        'preferencesLabel' => 'Preferences',
        'preferencesDescription' => 'Remember optional settings such as display preferences.',
    ];
    public array $copy = [];
    public array $siteCopy = [];
    public array $categories = ['analytics' => true, 'marketing' => true, 'preferences' => true];
    public string $position = 'bottom';
    public string $accent = '#385EC7';
    public string $surface = '#FFFFFF';
    public string $text = '#1F2328';
    public int|string $lifetimeDays = 180;
    public string $policyVersion = '1';
    public bool $google = false;
    public bool $log = false;
    public int|string $retentionDays = 180;
    public bool $autoBlock = false;

    protected function defineRules(): array
    {
        return [
            [['policyVersion', 'accent', 'surface', 'text', 'position', 'lifetimeDays', 'retentionDays'], 'required'],
            [['accent', 'surface', 'text'], 'match', 'pattern' => '/^#[0-9a-f]{6}$/iD'],
            [['policyVersion'], 'match', 'pattern' => '/^[a-z0-9][a-z0-9._-]{0,31}$/iD'],
            [['position'], 'in', 'range' => ['top', 'bottom']],
            [['lifetimeDays', 'retentionDays'], 'integer', 'min' => 1, 'max' => 365],
            [['google', 'log', 'autoBlock'], 'boolean'],
            [['categories', 'copy', 'siteCopy'], 'safe'],
        ];
    }

    public function enabled(): array
    {
        return array_values(array_filter(self::CATEGORIES, fn(string $category) => !empty($this->categories[$category])));
    }
}
