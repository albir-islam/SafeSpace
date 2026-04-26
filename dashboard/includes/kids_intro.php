<?php
/**
 * Kids Section intro header.
 *
 * Usage:
 *   $kids_intro_title = 'Kids Mood Tracker';
 *   $kids_intro_subtitle = 'Pick a feeling and learn calm skills.';
 *   $kids_intro_badges = [ '⭐ Earn stars', '🫶 Calm tips', '📅 Track progress' ];
 *   include __DIR__ . '/kids_intro.php';
 */

$kids_intro_title = $kids_intro_title ?? 'Kids Section';
$kids_intro_subtitle = $kids_intro_subtitle ?? 'Welcome! Choose something fun and healthy to do today.';
$kids_intro_badges = (isset($kids_intro_badges) && is_array($kids_intro_badges)) ? $kids_intro_badges : [];
?>

<div class="kids-hero">
    <h1><?php echo htmlspecialchars($kids_intro_title); ?></h1>
    <p><?php echo htmlspecialchars($kids_intro_subtitle); ?></p>

    <?php if (!empty($kids_intro_badges)): ?>
        <div class="kids-hero-row">
            <?php foreach ($kids_intro_badges as $b): ?>
                <span class="kids-pill"><?php echo htmlspecialchars($b); ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
