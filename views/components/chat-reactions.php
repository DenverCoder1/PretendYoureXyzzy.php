<?php
declare(strict_types=1);

$reactions = [
    ['emoji' => '👋', 'key' => 'reactionWave', 'label' => 'Wave'],
    ['emoji' => '😂', 'key' => 'reactionLaugh', 'label' => 'Laugh'],
    ['emoji' => '❤️', 'key' => 'reactionHeart', 'label' => 'Heart'],
    ['emoji' => '😍', 'key' => 'reactionHeartEyes', 'label' => 'Heart eyes'],
    ['emoji' => '😮', 'key' => 'reactionShocked', 'label' => 'Shocked'],
    ['emoji' => '😢', 'key' => 'reactionSad', 'label' => 'Crying'],
    ['emoji' => '🥰', 'key' => 'reactionLoved', 'label' => 'Feeling loved'],
];
?>
              <div class="chat-reactions mt-2" role="group" data-i18n-aria="quickReactions" aria-label="Quick reactions">
                <?php foreach ($reactions as $reaction): ?>
                  <button class="chat-reaction btn btn-light" type="button" data-chat-reaction="<?= $reaction['emoji'] ?>" data-i18n-aria="<?= $reaction['key'] ?>" data-i18n-title="<?= $reaction['key'] ?>" aria-label="<?= $reaction['label'] ?>" title="<?= $reaction['label'] ?>"><?= $reaction['emoji'] ?></button>
                <?php endforeach; ?>
              </div>
