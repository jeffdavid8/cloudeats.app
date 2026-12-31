FROM php:8-cli

RUN docker-php-ext-install pdo_mysql

WORKDIR /probe
COPY html/index.php html/index.php
COPY html/includes/app.php html/includes/mb.bootstrap.php html/includes/util.php html/includes/database.php html/includes/SecurityHeaders.php html/includes/AuthManager.php html/includes/EventLogger.php html/includes/MaintenanceMode.php html/includes/OAuthHandler.php html/includes/User.php html/includes/
COPY html/includes/Services/AnalyticsService.php html/includes/Services/AnalyticsStorage.php html/includes/Services/
COPY html/includes/classes/HolodeckDatabase.class.php html/includes/classes/HolodeckRequestPolicy.class.php html/includes/classes/HolodeckSocket.class.php html/includes/classes/HolodeckStorage.class.php html/includes/classes/
COPY html/includes/models/storage.model.php html/includes/models/
COPY html/includes/storage/FileStorageManager.php html/includes/storage/StorageProviderInterface.php html/includes/storage/LocalStorageProvider.php html/includes/storage/GoogleCloudStorageProvider.php html/includes/storage/
COPY html/apps/admin/includes/UserManager.php html/apps/admin/includes/
COPY html/apps/neighborhub/neighborhub.app.php html/apps/neighborhub/neighborhub.api.php html/apps/neighborhub/
COPY html/apps/neighborhub/includes/classes/WalkInCheckout.class.php html/apps/neighborhub/includes/classes/WalkInPricing.class.php html/apps/neighborhub/includes/classes/assetmanager.class.php html/apps/neighborhub/includes/classes/HubSignalingEngine.class.php html/apps/neighborhub/includes/classes/NeighborhubReporting.class.php html/apps/neighborhub/includes/classes/
COPY html/apps/neighborhub/includes/models/menu.model.php html/apps/neighborhub/includes/models/merchant.model.php html/apps/neighborhub/includes/models/order.model.php html/apps/neighborhub/includes/models/courier.model.php html/apps/neighborhub/includes/models/customer.model.php html/apps/neighborhub/includes/models/notification.model.php html/apps/neighborhub/includes/models/
COPY html/apps/neighborhub/actions/order/create.order.action.php html/apps/neighborhub/actions/order/
COPY html/apps/neighborhub/views/components/cards/pending_order_card.php html/apps/neighborhub/views/components/cards/confirmed_order_card.php html/apps/neighborhub/views/components/cards/ready_order_card.php html/apps/neighborhub/views/components/cards/
COPY html/apps/vault/vault.app.php html/apps/vault/
COPY html/apps/vault/includes/models/vault.model.php html/apps/vault/includes/models/
COPY holodeck/LoopbackRouter.php holodeck/
COPY holodeck/WalkInQuoteAssertion.php holodeck/
COPY holodeck/WalkInOrderAssertion.php holodeck/
COPY holodeck/WalkInSideEffectAssertion.php holodeck/

WORKDIR /probe/html
USER 65534:65534
CMD ["false"]
