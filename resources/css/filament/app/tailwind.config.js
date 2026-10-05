import preset from '../../../../vendor/filament/filament/tailwind.config.preset';

export default {
    presets: [preset],
    content: [
        './app/Filament/**/*.php',
        './resources/views/filament/**/*.blade.php',
        './modules/**/Filament/**/*.php',
        './modules/**/Http/Livewire/**/*.php',
        './modules/**/resources/views/**/*.blade.php',
        './vendor/filament/**/*.blade.php',
    ],
};
