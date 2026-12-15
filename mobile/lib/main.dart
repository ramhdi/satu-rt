import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'features/status/status_screen.dart';

void main() {
  runApp(const ProviderScope(child: SatuRtApp()));
}

class SatuRtApp extends StatelessWidget {
  const SatuRtApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Satu RT',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF1B6B50)),
        useMaterial3: true,
      ),
      home: const StatusScreen(),
    );
  }
}
