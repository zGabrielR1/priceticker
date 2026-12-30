/// Day/month and time, in the phone's time zone.
String formatDateTime(Object? iso) {
  final date = DateTime.tryParse('$iso')?.toLocal();
  if (date == null) return '—';
  String two(int n) => n.toString().padLeft(2, '0');
  return '${two(date.day)}/${two(date.month)} ${two(date.hour)}:${two(date.minute)}';
}

/// The API's watch types, as shown to people.
String watchTypeLabel(String type) => switch (type) {
  'product' => 'Produto',
  'family' => 'Família',
  'category' => 'Categoria',
  'brand' => 'Marca',
  'coupon' => 'Cupom',
  _ => type,
};
