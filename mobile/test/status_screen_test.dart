import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:satu_rt/features/status/server_status.dart';
import 'package:satu_rt/features/status/status_screen.dart';

Widget _app(Override override) => ProviderScope(
  overrides: [override],
  child: const MaterialApp(home: StatusScreen()),
);

void main() {
  testWidgets('shows connected state with service checks', (tester) async {
    await tester.pumpWidget(
      _app(
        serverStatusProvider.overrideWith(
          (ref) async => const ServerStatus(
            ok: true,
            checks: {'database': 'up', 'ocr': 'up'},
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Server terhubung'), findsOneWidget);
    expect(find.text('Basis data'), findsOneWidget);
    expect(find.text('Aktif'), findsNWidgets(2));
  });

  testWidgets('shows offline message with retry on error', (tester) async {
    await tester.pumpWidget(
      _app(
        serverStatusProvider.overrideWith(
          (ref) async => throw Exception('no network'),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Tidak dapat terhubung ke server'), findsOneWidget);
    expect(find.text('Coba lagi'), findsOneWidget);
  });
}
