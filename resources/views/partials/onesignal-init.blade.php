@if(config('services.onesignal.app_id'))
<script src="https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js" defer></script>
<script>
  window.OneSignalDeferred = window.OneSignalDeferred || [];
  OneSignalDeferred.push(async function(OneSignal) {
    try {
      await OneSignal.init({
        appId: @json(config('services.onesignal.app_id')),
        allowLocalhostAsSecureOrigin: true,
      });

      const currentUserId = @json(auth()->check() ? (string) auth()->user()->id : null);

      async function syncOneSignalUser() {
        if (!currentUserId) return;
        try {
          if (OneSignal.User && OneSignal.User.externalId !== currentUserId) {
            await OneSignal.login(currentUserId);
          }
        } catch (e) {
          console.warn('OneSignal login warning:', e);
        }
      }

      if (OneSignal.User && OneSignal.User.PushSubscription) {
        OneSignal.User.PushSubscription.addEventListener('change', async function(event) {
          if (event && event.current && event.current.optedIn) {
            await syncOneSignalUser();
          }
        });
      }

      if (typeof Notification !== 'undefined' && Notification.permission === 'granted') {
        if (OneSignal.User && OneSignal.User.PushSubscription && !OneSignal.User.PushSubscription.optedIn) {
          try {
            await OneSignal.User.PushSubscription.optIn();
          } catch (e) {
            console.warn('OneSignal optIn warning:', e);
          }
        }
        await syncOneSignalUser();
      } else {
        await syncOneSignalUser();
        try {
          await OneSignal.Slidedown.promptPush();
        } catch (e) {
          console.warn('OneSignal prompt warning:', e);
        }
      }
    } catch (e) {
      console.warn('OneSignal init warning:', e);
    }
  });
</script>
@endif
