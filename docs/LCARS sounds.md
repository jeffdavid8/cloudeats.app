# LCARS sound reference

The existing audio clips are in `html/audio/star trek sounds/`. Use only clips
you have permission to deploy and play. The Nebula UI storefront theme does not
play sounds automatically.

## Playing a sound

Call the existing `play()` function from a user action:

```html
<button type="button" onclick="play('/audio/star trek sounds/processing2.mp3')">
  Process
</button>
```

Or use `mb.play()` with the same full path. The existing `mb.audio()` helper
accepts a filename without the `.mp3` extension:

```js
mb.audio('processing2');
```

These helpers use the shared `#audio-player`, so another sound replaces the
current one. Browsers may block playback until a user interacts with the page;
playback errors are logged to the browser console. Use sound sparingly and
provide an opt-in or mute control before adding sounds to an interface.

## Starting points

The following filenames are present in the library; audition them before
choosing a cue, as their exact sound and duration vary.

| Candidate use | Filename |
| --- | --- |
| Processing | `processing.mp3`, `processing2.mp3`, `processing3.mp3` |
| Input confirmation | `input_ok_1_clean.mp3`, `keyok1.mp3` |
| Input error | `input_failed_clean.mp3`, `computer_error.mp3` |
| Navigation or interaction | `computer_activate.mp3`, `computerbeep_18.mp3` |
| Notifications | `incoming_message.mp3`, `alert01.mp3` |

Browse the audio directory for the complete collection. Keep visual feedback
available when sound is muted or cannot play.
