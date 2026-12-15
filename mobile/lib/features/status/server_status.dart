import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';

/// Result of GET /api/v1/health.
class ServerStatus {
  const ServerStatus({required this.ok, required this.checks});

  final bool ok;
  final Map<String, String> checks;

  factory ServerStatus.fromJson(Map<String, dynamic> json) {
    final raw = (json['checks'] as Map<String, dynamic>? ?? {});
    return ServerStatus(
      ok: json['status'] == 'ok',
      checks: raw.map((k, v) => MapEntry(k, v.toString())),
    );
  }
}

// TODO(P2): replace with the client generated from the backend OpenAPI spec.
final serverStatusProvider = FutureProvider.autoDispose<ServerStatus>((
  ref,
) async {
  final dio = ref.watch(dioProvider);
  // 503 means "reachable but degraded" and still carries a useful body.
  final res = await dio.get<Map<String, dynamic>>(
    '/health',
    options: Options(validateStatus: (s) => s == 200 || s == 503),
  );
  return ServerStatus.fromJson(res.data ?? {});
});
