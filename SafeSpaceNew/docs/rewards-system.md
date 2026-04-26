# Safe Space Reward System

## Overview
The rewards module is implemented as an isolated component and does not modify existing authentication or core login workflows.

### Core data model
- `points_ledger`: immutable audit trail for all point transactions (+/-)
- `user_profiles`: monthly reward state (`monthly_points`, `tier_status`)
- `badges`: badge milestones by required lifetime points
- `user_badges`: earned badges per user (idempotent via composite PK)
- `rewards_catalog`: redeemable rewards and point costs
- `reward_redemptions`: redemption history
- `reward_event_logs`: operational log for rewards actions

## Tier rules
Tier status is based on **monthly points**:
- Bronze: `0+`
- Silver: `500+`
- Gold: `1500+`

Thresholds are configurable via environment variables:
- `SS_REWARD_TIER_BRONZE_MIN`
- `SS_REWARD_TIER_SILVER_MIN`
- `SS_REWARD_TIER_GOLD_MIN`

## Badge logic
- Badge eligibility is evaluated on every points transaction.
- Eligibility uses **lifetime points** (`SUM(points_ledger.points)`), not monthly points.
- Awarding is idempotent via `INSERT IGNORE` into `user_badges` with PK `(user_id, badge_id)`.

## APIs
All APIs require logged-in session.

- `dashboard/api_points.php`
  - `GET`: summary + recent points history
  - `POST`: create points transaction for current user

- `dashboard/api_badges.php`
  - `GET`: all badges with earned/locked status for current user

- `dashboard/api_rewards.php`
  - `GET`: rewards catalog + redemption history + summary
  - `POST`: redeem a reward (`reward_id`)

- `dashboard/api_leaderboard.php`
  - `GET`: leaderboard by `period` and `category`
  - `period`: `daily|weekly|monthly|all`
  - `category`: `all|members|supporters|professionals`

## Frontend pages
- `dashboard/rewards_dashboard.php`
- `dashboard/badges.php`
- `dashboard/leaderboard.php`

## Monthly reset job
Script: `scripts/rewards_monthly_reset.php`

Behavior:
- Resets `user_profiles.monthly_points` to `0`
- Resets `user_profiles.tier_status` to `Bronze`
- Does **not** change lifetime points in `points_ledger`

### Schedule example (Linux cron)
```bash
0 0 1 * * /usr/bin/php /path/to/project/scripts/rewards_monthly_reset.php
```

### Schedule example (Windows Task Scheduler)
Run monthly with:
```powershell
php C:\xampp\htdocs\SafeSpaceNew\scripts\rewards_monthly_reset.php
```

## Migration
Use:
- `database/migrations_rewards.sql`

This migration can be applied independently and is safe to run multiple times.
