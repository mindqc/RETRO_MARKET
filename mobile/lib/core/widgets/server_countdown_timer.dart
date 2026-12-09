import 'dart:async';
import 'package:flutter/material.dart';
import '../theme/app_colors.dart';
import '../theme/app_typography.dart';
import '../theme/design_tokens.dart';

/// ServerCountdownTimer displays a live tick-down timer synchronized with auction or order expiration
/// Features Anti-Sniping warning alert styling when <= 120 seconds remain (BR-AU-04).
/// Styled in the warm cream-gold pill language from the approved Home reference.
class ServerCountdownTimer extends StatefulWidget {
  final DateTime endsAt;
  final VoidCallback? onExpired;
  final int extendedCount;
  final bool isCompact;
  final bool showMinutesSecondsOnly;
  final DateTime Function()? customClock;

  const ServerCountdownTimer({
    super.key,
    required this.endsAt,
    this.onExpired,
    this.extendedCount = 0,
    this.isCompact = false,
    this.showMinutesSecondsOnly = false,
    this.customClock,
  });

  @override
  State<ServerCountdownTimer> createState() => _ServerCountdownTimerState();
}

class _ServerCountdownTimerState extends State<ServerCountdownTimer> {
  Timer? _timer;
  late Duration _remaining;
  bool _hasExpiredTriggered = false;

  @override
  void initState() {
    super.initState();
    _updateRemaining(notifyImmediately: false);
    _ensureTimerRunning();
  }

  @override
  void didUpdateWidget(covariant ServerCountdownTimer oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.endsAt != widget.endsAt) {
      final now =
          widget.customClock != null ? widget.customClock!() : DateTime.now();
      if (widget.endsAt.isAfter(now)) {
        _hasExpiredTriggered = false;
      }
      _updateRemaining(notifyImmediately: false);
      _ensureTimerRunning();
    }
  }

  void _ensureTimerRunning() {
    if (_remaining == Duration.zero) {
      _timer?.cancel();
      _timer = null;
      return;
    }
    if (_timer == null || !_timer!.isActive) {
      _timer?.cancel();
      _timer = Timer.periodic(const Duration(seconds: 1), (_) => _tick());
    }
  }

  void _updateRemaining({bool notifyImmediately = true}) {
    final now =
        widget.customClock != null ? widget.customClock!() : DateTime.now();
    final difference = widget.endsAt.difference(now);
    _remaining = difference.isNegative ? Duration.zero : difference;
    if (_remaining == Duration.zero) {
      _timer?.cancel();
      _timer = null;
      if (!_hasExpiredTriggered) {
        _hasExpiredTriggered = true;
        if (notifyImmediately) {
          widget.onExpired?.call();
        } else {
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (mounted) {
              widget.onExpired?.call();
            }
          });
        }
      }
    }
  }

  void _tick() {
    if (!mounted) return;
    setState(() {
      _updateRemaining();
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _timer = null;
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final isEndingSoon = _remaining.inSeconds > 0 && _remaining.inSeconds <= 120;
    final isExpired = _remaining == Duration.zero;

    final timerColor = isExpired
        ? AppColors.textMuted
        : (isEndingSoon ? AppColors.priceCrimson : AppColors.creamBadgeText);

    final backgroundColor = isEndingSoon
        ? AppColors.priceCrimsonSoft
        : (isExpired ? AppColors.surfaceWarm : AppColors.creamBadgeBg);

    final formattedText = _formatDuration(_remaining);

    return RepaintBoundary(
      child: Container(
        padding: EdgeInsets.symmetric(
          horizontal: widget.isCompact ? 8 : 11,
          vertical: widget.isCompact ? 4 : 6,
        ),
        decoration: BoxDecoration(
          color: backgroundColor,
          borderRadius: BorderRadius.circular(DesignTokens.radiusSm),
          border: Border.all(
            color: isEndingSoon
                ? AppColors.priceCrimsonBorder
                : AppColors.creamBadgeBorder,
            width: isEndingSoon ? 1.4 : 1.0,
          ),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(
              isEndingSoon ? Icons.timer_outlined : Icons.schedule_outlined,
              size: widget.isCompact ? 13 : 15,
              color: timerColor,
            ),
            const SizedBox(width: 4),
            Text(
              formattedText,
              style: AppTypography.countdownTimer.copyWith(
                color: timerColor,
                fontSize: widget.isCompact ? 11 : 13,
                fontWeight: FontWeight.w800,
              ),
            ),
            if (widget.extendedCount > 0) ...[
              const SizedBox(width: 5),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
                decoration: BoxDecoration(
                  color: AppColors.starGold,
                  borderRadius: BorderRadius.circular(DesignTokens.radiusFull),
                ),
                child: Text(
                  '+${widget.extendedCount}',
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textCharcoal,
                    fontWeight: FontWeight.w800,
                    fontSize: 9.5,
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  String _formatDuration(Duration duration) {
    if (widget.showMinutesSecondsOnly) {
      if (duration == Duration.zero) return '00:00';
      final totalMinutes = duration.inMinutes.toString().padLeft(2, '0');
      final seconds = duration.inSeconds.remainder(60).toString().padLeft(2, '0');
      return '$totalMinutes:$seconds';
    }

    if (duration == Duration.zero) return '00:00:00';

    final days = duration.inDays;
    final hours = duration.inHours.remainder(24).toString().padLeft(2, '0');
    final minutes = duration.inMinutes.remainder(60).toString().padLeft(2, '0');
    final seconds = duration.inSeconds.remainder(60).toString().padLeft(2, '0');

    if (days > 0) {
      return '${days}d $hours:$minutes:$seconds';
    }
    return '$hours:$minutes:$seconds';
  }
}
