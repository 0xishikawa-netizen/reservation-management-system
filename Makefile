# 予約・顧客管理システム — よく使う操作のショートカット
# 事前に README の「ローカル環境の構築」を済ませてください。

SAIL := ./vendor/bin/sail

.PHONY: help up down restart migrate fresh demo test tinker logs queue schedule

help:
	@echo "make up        - コンテナ起動 (sail up -d)"
	@echo "make down      - コンテナ停止"
	@echo "make migrate   - php artisan migrate"
	@echo "make fresh     - migrate:fresh --seed （ローカルのみ）"
	@echo "make demo      - DB を再作成しデモ用マスタを投入（ローカルのみ）"
	@echo "make test      - php artisan test"
	@echo "make queue     - queue:work（前景）"
	@echo "make schedule  - schedule:work（前景）"
	@echo "make logs      - tail storage/logs/laravel-*.log"

up:        ; $(SAIL) up -d
down:      ; $(SAIL) down
restart:   ; $(SAIL) down && $(SAIL) up -d
migrate:   ; $(SAIL) artisan migrate
fresh:     ; $(SAIL) artisan migrate:fresh --seed
demo:      ; $(SAIL) artisan migrate:fresh --seed && $(SAIL) artisan db:seed --class=DemoMasterSeeder
test:      ; $(SAIL) artisan test
tinker:    ; $(SAIL) artisan tinker
queue:     ; $(SAIL) artisan queue:work --tries=3
schedule:  ; $(SAIL) artisan schedule:work
logs:      ; tail -n 200 -f storage/logs/laravel-*.log
