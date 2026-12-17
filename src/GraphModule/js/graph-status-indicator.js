/**
 * @file
 * Keeps the pulse of each status indicator in time with the page's clock.
 *
 * The Status page replaces its table every few seconds, and a new circle starts its CSS animation again. Starting every
 * pulse at the start of the page's timeline puts each pulse of a refreshed table where the replaced pulse was.
 */

((Drupal) => {
  Drupal.behaviors.graphStatusIndicator = {
    attach(context) {
      context.querySelectorAll('.graph-status-indicator__circle').forEach((circle) => {
        // The pulse is the animation of the circle's ::after.
        circle.getAnimations({ subtree: true }).forEach((animation) => {
          animation.startTime = 0;
        });
      });
    },
  };
})(Drupal);
