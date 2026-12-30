import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api_client.dart';
import '../../core/format.dart';

class DealFeedScreen extends StatefulWidget {
  const DealFeedScreen({super.key});

  @override
  State<DealFeedScreen> createState() => _DealFeedScreenState();
}

class _DealFeedScreenState extends State<DealFeedScreen> {
  List<dynamic> _deals = [];
  List<dynamic> _sources = [];
  bool _loading = true;
  String? _error;
  String _search = '';
  String? _source;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _load();
    _timer = Timer.periodic(const Duration(minutes: 1), (_) {
      if (!_loading &&
          WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed) {
        _load();
      }
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final api = context.read<ApiClient>();
      final result = await Future.wait([
        api.get('/api/v1/deals'),
        api.get('/api/v1/discovery/sources'),
      ]);
      if (!mounted) return;
      setState(() {
        _deals = result[0]['data'] as List<dynamic>;
        _sources = result[1]['data'] as List<dynamic>;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error =
            'Não foi possível atualizar as ofertas. Confira a conexão e tente de novo.';
      });
    } finally {
      if (mounted) {
        setState(() {
          _loading = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final fresh = _deals.where((d) {
      final expiry = DateTime.tryParse(d['expires_at'] as String? ?? '');
      return expiry != null && expiry.isAfter(DateTime.now());
    });
    final deals = fresh
        .where(
          (d) =>
              (d['title'] as String).toLowerCase().contains(
                _search.toLowerCase(),
              ) &&
              (_source == null || d['source'] == _source),
        )
        .toList();
    return Scaffold(
      appBar: AppBar(
        title: const Text('Seu radar de ofertas'),
        actions: [
          IconButton(
            onPressed: _loading ? null : _load,
            tooltip: 'Atualizar',
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            Text(
              'Bons preços, direto da loja.',
              style: Theme.of(context).textTheme.headlineMedium,
            ),
            const SizedBox(height: 8),
            const Text(
              'Ofertas dos seus monitoramentos. Os preços mudam: confira estoque e frete na loja.',
            ),
            const SizedBox(height: 20),
            TextField(
              onChanged: (v) => setState(() {
                _search = v;
              }),
              decoration: const InputDecoration(
                prefixIcon: Icon(Icons.search),
                hintText: 'Buscar produto',
                border: OutlineInputBorder(),
              ),
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              children: [
                ChoiceChip(
                  label: const Text('Todas as lojas'),
                  selected: _source == null,
                  onSelected: (_) => setState(() {
                    _source = null;
                  }),
                ),
                for (final s in _sources)
                  ChoiceChip(
                    label: Text(s['name'] as String),
                    selected: _source == s['id'],
                    onSelected: (_) => setState(() {
                      _source = s['id'] as String;
                    }),
                  ),
              ],
            ),
            if (_loading)
              const Padding(
                padding: EdgeInsets.all(24),
                child: Center(child: CircularProgressIndicator()),
              ),
            if (_error != null)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    children: [
                      Text(_error!),
                      TextButton(
                        onPressed: _load,
                        child: const Text('Tentar de novo'),
                      ),
                    ],
                  ),
                ),
              ),
            if (!_loading && _error == null && deals.isEmpty)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    children: [
                      const Icon(Icons.radar, size: 48),
                      const SizedBox(height: 12),
                      const Text('Esperando um preço que valha a pena.'),
                      const SizedBox(height: 8),
                      Text(
                        _sources.isEmpty
                            ? 'Nenhuma loja está configurada neste servidor.'
                            : 'Crie um monitoramento com palavras-chave e preço desejado. Descontos pelo histórico precisam de pelo menos sete dias de preços.',
                      ),
                      TextButton(
                        onPressed: () => context.go('/watches/create'),
                        child: const Text('Criar monitoramento'),
                      ),
                    ],
                  ),
                ),
              ),
            for (final d in deals)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(20),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '${d['source']} · ${d['watch_name']}',
                        style: Theme.of(context).textTheme.labelLarge,
                      ),
                      const SizedBox(height: 8),
                      Text(
                        d['title'] as String,
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                      const SizedBox(height: 12),
                      Text(
                        'R\$ ${double.parse('${d['price']}').toStringAsFixed(2).replaceAll('.', ',')}',
                        style: Theme.of(context).textTheme.headlineMedium,
                      ),
                      const SizedBox(height: 8),
                      Text(d['reason'] as String),
                      Text('Verificado em ${formatDateTime(d['observed_at'])}'),
                      const SizedBox(height: 12),
                      FilledButton.icon(
                        icon: const Icon(Icons.open_in_new),
                        label: const Text('Abrir loja'),
                        onPressed: () async {
                          final uri = Uri.tryParse(d['url'] as String);
                          final opened =
                              uri != null &&
                              uri.scheme == 'https' &&
                              await launchUrl(
                                uri,
                                mode: LaunchMode.externalApplication,
                              );
                          if (!opened && context.mounted) {
                            ScaffoldMessenger.of(context).showSnackBar(
                              const SnackBar(
                                content: Text('Não foi possível abrir a loja.'),
                              ),
                            );
                          }
                        },
                      ),
                    ],
                  ),
                ),
              ),
            if (_sources.isNotEmpty) ...[
              const SizedBox(height: 24),
              Text(
                'Situação das lojas',
                style: Theme.of(context).textTheme.titleMedium,
              ),
              for (final s in _sources)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: Icon(
                    s['state'] == 'healthy'
                        ? Icons.check_circle_outline
                        : Icons.schedule,
                  ),
                  title: Text(s['name'] as String),
                  subtitle: Text(switch (s['state']) {
                    'healthy' =>
                      'Última verificação: ${formatDateTime(s['status']['checked_at'])}',
                    'stale' =>
                      'Atualização atrasada. Os preços podem ter mudado.',
                    'failed' =>
                      'A última verificação falhou. Aguardando a próxima.',
                    _ => 'Aguardando a primeira verificação',
                  }),
                ),
            ],
          ],
        ),
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: 0,
        onDestinationSelected: (i) {
          if (i == 1) context.go('/watches');
          if (i == 2) context.go('/alerts');
        },
        destinations: const [
          NavigationDestination(icon: Icon(Icons.radar), label: 'Ofertas'),
          NavigationDestination(
            icon: Icon(Icons.bookmark_border),
            label: 'Monitorando',
          ),
          NavigationDestination(
            icon: Icon(Icons.notifications_outlined),
            label: 'Avisos',
          ),
        ],
      ),
    );
  }
}
