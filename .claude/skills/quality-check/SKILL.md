---
name: quality-check
description: コード変更後や完了報告の前に、品質ゲートを実行して結果を報告する。説明や調査だけの依頼では使わない。
---

# 品質ゲート

1. `npm run check:safety`
2. `npm run test` と `npm run build`
3. PHP を変えた場合は `./vendor/bin/sail bin pint --test` と `./vendor/bin/sail artisan test`
4. 失敗は原因を直して再実行する。実行できなかった項目は理由とともに「未実施」と報告する
