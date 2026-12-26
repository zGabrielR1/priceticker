<?php

// Short buying guides. `sections` is heading => paragraph.
return [
    'placa-de-video' => [
        'title' => 'Como escolher uma placa de vídeo',
        'summary' => 'Resolução, VRAM e fonte: o que olhar antes do preço.',
        'category' => 'gpu',
        'sections' => [
            'Comece pelo monitor' => 'A resolução define quanto de placa você precisa. Em 1080p, modelos de entrada e intermediários dão conta da maioria dos jogos. Em 1440p e 4K, a placa pesa muito mais do que o processador.',
            'VRAM não se troca depois' => 'Texturas altas e resoluções maiores consomem memória de vídeo. Para jogos novos, 8 GB já é o limite em 1080p. Com 12 GB ou 16 GB a placa envelhece melhor.',
            'Confira a fonte e o gabinete' => 'Veja a potência recomendada pelo fabricante, os conectores de energia e o comprimento da placa. Uma fonte nova pode mudar qual opção sai mais barata.',
            'Mesmo chip, preços diferentes' => 'Placas com o mesmo chip têm desempenho parecido. A diferença fica no cooler, no ruído e na garantia, então compare primeiro pelo modelo da GPU.',
        ],
    ],
    'ddr4-ou-ddr5' => [
        'title' => 'DDR4 ou DDR5?',
        'summary' => 'A placa-mãe decide. Veja como não comprar o módulo errado.',
        'category' => 'ram',
        'sections' => [
            'Não são compatíveis entre si' => 'O encaixe é diferente. A placa-mãe aceita DDR4 ou DDR5, e o processador também precisa suportar o tipo escolhido.',
            'AM4 usa DDR4, AM5 usa DDR5' => 'Nas plataformas AMD a regra é direta. Na Intel LGA 1700 há placas das duas versões, então confira o nome exato do modelo.',
            'Prefira dois módulos' => 'Dois módulos iguais trabalham em canal duplo e rendem mais do que um só com a mesma capacidade. Comprar um kit evita incompatibilidade.',
            'Ative o perfil na BIOS' => 'A memória costuma iniciar em uma velocidade menor. Ative o perfil XMP ou EXPO para usar a frequência anunciada.',
        ],
    ],
    'fonte' => [
        'title' => 'Como escolher a fonte',
        'summary' => 'Potência real, certificação e conectores sem exagero.',
        'category' => 'psu',
        'sections' => [
            'Some o consumo e deixe folga' => 'Some processador e placa de vídeo, acrescente cerca de 100 W para o resto e deixe uns 30% de folga. A recomendação do fabricante da placa de vídeo é um bom ponto de partida.',
            'O selo 80 Plus mede eficiência' => 'Ele indica quanto da energia vira calor. Não garante sozinho a qualidade da fonte, então procure também testes do modelo e a garantia.',
            'Olhe os conectores' => 'Placas de vídeo novas podem pedir o conector de 12 V de 16 pinos. Confira também a quantidade de cabos PCIe e do processador.',
            'Não economize aqui' => 'A fonte alimenta todas as peças. Desconfie de potência alta com preço muito baixo e sem marca conhecida.',
        ],
    ],
];
