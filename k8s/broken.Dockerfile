# A version that starts but answers badly, to prove that it never reaches a visitor. Never published.
FROM myflow-app:latest
USER root
RUN sed -i 's/public function __invoke(): JsonResponse/public function __invoke(): JsonResponse { abort(500); } public function old(): JsonResponse/' app/Http/Controllers/HealthController.php
USER www-data
