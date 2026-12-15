import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'server_status.dart';

const _labels = {'database': 'Basis data', 'ocr': 'Layanan pindai (OCR)'};

class StatusScreen extends ConsumerWidget {
  const StatusScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final status = ref.watch(serverStatusProvider);
    final text = Theme.of(context).textTheme;

    return Scaffold(
      appBar: AppBar(title: const Text('Satu RT')),
      body: Padding(
        padding: const EdgeInsets.all(24),
        child: status.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (_, _) => _Message(
            icon: Icons.cloud_off,
            color: Colors.red.shade700,
            title: 'Tidak dapat terhubung ke server',
            body: 'Periksa sambungan internet, lalu coba lagi.',
            onRetry: () => ref.invalidate(serverStatusProvider),
          ),
          data: (s) => ListView(
            children: [
              _Message(
                icon: s.ok ? Icons.check_circle : Icons.warning_amber,
                color: s.ok ? Colors.green.shade700 : Colors.orange.shade800,
                title: s.ok ? 'Server terhubung' : 'Server bermasalah',
                body: s.ok
                    ? 'Semua layanan berjalan.'
                    : 'Sebagian layanan tidak berjalan.',
                onRetry: () => ref.invalidate(serverStatusProvider),
              ),
              const SizedBox(height: 24),
              for (final e in s.checks.entries)
                ListTile(
                  title: Text(_labels[e.key] ?? e.key, style: text.titleMedium),
                  trailing: Text(
                    e.value == 'up' ? 'Aktif' : 'Mati',
                    style: text.titleMedium?.copyWith(
                      color: e.value == 'up'
                          ? Colors.green.shade700
                          : Colors.red.shade700,
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Message extends StatelessWidget {
  const _Message({
    required this.icon,
    required this.color,
    required this.title,
    required this.body,
    required this.onRetry,
  });

  final IconData icon;
  final Color color;
  final String title;
  final String body;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Column(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        Icon(icon, size: 72, color: color),
        const SizedBox(height: 16),
        Text(title, style: text.headlineSmall, textAlign: TextAlign.center),
        const SizedBox(height: 8),
        Text(body, style: text.bodyLarge, textAlign: TextAlign.center),
        const SizedBox(height: 24),
        FilledButton(
          style: FilledButton.styleFrom(minimumSize: const Size(160, 56)),
          onPressed: onRetry,
          child: const Text('Coba lagi'),
        ),
      ],
    );
  }
}
