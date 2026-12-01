// EasyVent static fan curves, 1.2 kg/m³. Coordinates follow the black fan line
// of the upper chart on each performance page, including the tabulated duty.
window.VensisThgtCatalogAddition={
  "series": [
    {
      "id": "THGT",
      "code": "THGT",
      "manufacturer": "Soler & Palau",
      "title": "Axial Smoke Extract Fans",
      "categories": [
        "Axial Fan",
        "Duct Fan",
        "Smoke Exhaust Fan"
      ],
      "description": {
        "general": [
          "Short-cased axial smoke extract fan with adjustable-pitch blades and a hot-dip galvanised steel casing."
        ],
        "motor": [
          "Three-phase IE3 motor, IP55, class H insulation, suitable for inverter control."
        ],
        "applications": [
          "Horizontal or vertical installation for smoke extraction."
        ]
      },
      "media": {
        "image": "assets/products/soler-palau/thgt.webp"
      },
      "catalogue": {
        "pdf": "assets/products/soler-palau/thgt-easyvent/selection-sheets.pdf",
        "page": 1
      },
      "modelIds": [
        "SP|THGT|5116547000",
        "SP|THGT|5156547300"
      ]
    }
  ],
  "models": [
    {
      "id": "SP|THGT|5116547000",
      "seriesId": "THGT",
      "model": "THGT/4-1000-6/26 BC 15kW (400V50Hz) F400 IE3 V5",
      "display": "THGT/4-1000-6/26 BC 15kW (400V50Hz) F400 IE3 V5",
      "altModel": "THGT/4-1000-6/26 BC 15kW (400V50Hz) F400 IE3 V5",
      "media": {
        "image": "assets/products/soler-palau/thgt.webp",
        "dimensionImage": "assets/products/soler-palau/thgt-easyvent/dimensions.webp"
      },
      "description": {
        "general": [
          "Short-cased axial smoke extract fan with adjustable-pitch blades and a hot-dip galvanised steel casing.",
          "EasyVent duty point: 50,287 m³/h at 486 Pa static pressure (1.2 kg/m³).",
          "Price per fan includes one set of mounting feet, two counterflanges and four 150 kg steel spring vibration isolators."
        ],
        "motor": [
          "Three-phase IE3 motor, IP55, class H insulation, suitable for inverter control."
        ],
        "applications": [
          "Horizontal or vertical installation for smoke extraction."
        ]
      },
      "pricing": {
        "listPrice": 6384,
        "currency": "EUR"
      },
      "source": {
        "page": 2,
        "catalogue": "assets/products/soler-palau/thgt-easyvent/selection-sheets.pdf"
      },
      "verification": {
        "status": "catalog-source",
        "sourceCatalogue": "assets/products/soler-palau/thgt-easyvent/selection-sheets.pdf",
        "sourcePage": 2
      },
      "motor": {
        "power": 15,
        "speed": 1472,
        "voltage": "400/690 V",
        "frequency": "50 Hz",
        "current": 27.9,
        "sound": 81
      },
      "technical": {
        "productCode": "5116547000",
        "generalCode": "G64106150U0",
        "diameterMm": 1000,
        "blades": 6,
        "bladeAngleDegrees": 26,
        "weight": 222,
        "dimensions": {
          "AC": 450,
          "B": 1000,
          "Cmax": 767,
          "D": 1070,
          "E": 1105,
          "F": 15,
          "N": 16
        },
        "poles": 4,
        "phase": "Three-phase",
        "ipClass": "IP55",
        "insulationClass": "H",
        "efficiencyClass": "IE3",
        "fireRating": "F400",
        "fanType": "Axial",
        "mountType": "Duct",
        "productGroup": "Smoke Exhaust Fan",
        "powerBasis": "nominal-motor-power",
        "soundBasis": "inlet-sound-pressure-3m",
        "currentReferenceVoltageV": 400,
        "currentAt690V": 16.2,
        "startingCurrentA": 200.9
      },
      "dimensions": {
        "unit": "mm",
        "headers": [
          "AC",
          "B",
          "Cmax",
          "D",
          "E",
          "F",
          "N"
        ],
        "values": {
          "AC": 450,
          "B": 1000,
          "Cmax": 767,
          "D": 1070,
          "E": 1105,
          "F": 15,
          "N": 16
        },
        "series": "THGT"
      },
      "performance": {
        "nominalAirflow": 50287,
        "maxAirflow": 67451,
        "precomputed": true,
        "interpolation": "linear",
        "sourcePoints": [
          [
            534.4,
            44058
          ],
          [
            533.0,
            44808
          ],
          [
            531.7,
            45627
          ],
          [
            528.4,
            46445
          ],
          [
            523.9,
            47263
          ],
          [
            517.0,
            48082
          ],
          [
            507.8,
            48900
          ],
          [
            496.3,
            49650
          ],
          [
            486,
            50287
          ],
          [
            482.6,
            50469
          ],
          [
            467.4,
            51287
          ],
          [
            450.5,
            52106
          ],
          [
            432.1,
            52924
          ],
          [
            412.8,
            53743
          ],
          [
            393.1,
            54493
          ],
          [
            372.9,
            55311
          ],
          [
            352.3,
            56130
          ],
          [
            332.1,
            56948
          ],
          [
            311.5,
            57766
          ],
          [
            291.3,
            58585
          ],
          [
            270.6,
            59335
          ],
          [
            249.5,
            60153
          ],
          [
            228.4,
            60972
          ],
          [
            207.3,
            61790
          ],
          [
            185.8,
            62609
          ],
          [
            163.8,
            63427
          ],
          [
            141.7,
            64177
          ],
          [
            119.7,
            64996
          ],
          [
            97.7,
            65814
          ],
          [
            75.7,
            66633
          ],
          [
            53.2,
            67451
          ]
        ],
        "sourceDuty": {
          "requestedAirflowM3h": 50000,
          "requestedStaticPressurePa": 480,
          "airflowM3h": 50287,
          "staticPressurePa": 486,
          "dynamicPressurePa": 190,
          "totalPressurePa": 676,
          "outputPowerKw": 13.5,
          "totalEfficiencyPercent": 70,
          "outletVelocityMs": 17.8,
          "densityKgM3": 1.2,
          "temperatureC": 20,
          "altitudeM": 23,
          "octaveBandsHz": [
            63,
            125,
            250,
            500,
            1000,
            2000,
            4000,
            8000
          ],
          "inletLwaDbA": [
            63,
            79,
            89,
            96,
            97,
            94,
            88,
            80
          ],
          "inletLwaOverallDbA": 101,
          "inletLpa3mDbA": [
            43,
            59,
            69,
            76,
            77,
            74,
            68,
            60
          ],
          "inletLpa3mOverallDbA": 81
        }
      }
    },
    {
      "id": "SP|THGT|5156547300",
      "seriesId": "THGT",
      "model": "THGT/4-1120-6/20 BC 15kW (400V50Hz) F400 IE3 V5",
      "display": "THGT/4-1120-6/20 BC 15kW (400V50Hz) F400 IE3 V5",
      "altModel": "THGT/4-1120-6/20 BC 15kW (400V50Hz) F400 IE3 V5",
      "media": {
        "image": "assets/products/soler-palau/thgt.webp",
        "dimensionImage": "assets/products/soler-palau/thgt-easyvent/dimensions.webp"
      },
      "description": {
        "general": [
          "Short-cased axial smoke extract fan with adjustable-pitch blades and a hot-dip galvanised steel casing.",
          "EasyVent duty point: 61,048 m³/h at 497 Pa static pressure (1.2 kg/m³).",
          "Price per fan includes one set of mounting feet, two counterflanges and four 150 kg steel spring vibration isolators."
        ],
        "motor": [
          "Three-phase IE3 motor, IP55, class H insulation, suitable for inverter control."
        ],
        "applications": [
          "Horizontal or vertical installation for smoke extraction."
        ]
      },
      "pricing": {
        "listPrice": 6843.6,
        "currency": "EUR"
      },
      "source": {
        "page": 6,
        "catalogue": "assets/products/soler-palau/thgt-easyvent/selection-sheets.pdf"
      },
      "verification": {
        "status": "catalog-source",
        "sourceCatalogue": "assets/products/soler-palau/thgt-easyvent/selection-sheets.pdf",
        "sourcePage": 6
      },
      "motor": {
        "power": 15,
        "speed": 1476,
        "voltage": "400/690 V",
        "frequency": "50 Hz",
        "current": 27.9,
        "sound": 84
      },
      "technical": {
        "productCode": "5156547300",
        "generalCode": "G64116150U0",
        "diameterMm": 1120,
        "blades": 6,
        "bladeAngleDegrees": 20,
        "weight": 238,
        "dimensions": {
          "AC": 500,
          "B": 1120,
          "Cmax": 950,
          "D": 1190,
          "E": 1225,
          "F": 15,
          "N": 20
        },
        "poles": 4,
        "phase": "Three-phase",
        "ipClass": "IP55",
        "insulationClass": "H",
        "efficiencyClass": "IE3",
        "fireRating": "F400",
        "fanType": "Axial",
        "mountType": "Duct",
        "productGroup": "Smoke Exhaust Fan",
        "powerBasis": "nominal-motor-power",
        "soundBasis": "inlet-sound-pressure-3m",
        "currentReferenceVoltageV": 400,
        "currentAt690V": 16.2,
        "startingCurrentA": 200.9
      },
      "dimensions": {
        "unit": "mm",
        "headers": [
          "AC",
          "B",
          "Cmax",
          "D",
          "E",
          "F",
          "N"
        ],
        "values": {
          "AC": 500,
          "B": 1120,
          "Cmax": 950,
          "D": 1190,
          "E": 1225,
          "F": 15,
          "N": 20
        },
        "series": "THGT"
      },
      "performance": {
        "nominalAirflow": 61048,
        "maxAirflow": 82864,
        "precomputed": true,
        "interpolation": "linear",
        "sourcePoints": [
          [
            596.2,
            47400
          ],
          [
            594.0,
            48593
          ],
          [
            591.9,
            49872
          ],
          [
            588.7,
            51066
          ],
          [
            584.4,
            52259
          ],
          [
            578.5,
            53538
          ],
          [
            571.0,
            54731
          ],
          [
            561.9,
            55925
          ],
          [
            550.7,
            57204
          ],
          [
            537.3,
            58397
          ],
          [
            520.7,
            59591
          ],
          [
            501.5,
            60870
          ],
          [
            497,
            61048
          ],
          [
            480.0,
            62063
          ],
          [
            456.5,
            63257
          ],
          [
            432.4,
            64535
          ],
          [
            407.3,
            65729
          ],
          [
            382.6,
            66922
          ],
          [
            358.0,
            68201
          ],
          [
            333.4,
            69395
          ],
          [
            308.8,
            70588
          ],
          [
            283.1,
            71867
          ],
          [
            255.8,
            73061
          ],
          [
            226.4,
            74254
          ],
          [
            192.7,
            75533
          ],
          [
            156.3,
            76726
          ],
          [
            119.3,
            77920
          ],
          [
            84.6,
            79113
          ],
          [
            54.1,
            80392
          ],
          [
            26.2,
            81586
          ],
          [
            0.0,
            82864
          ]
        ],
        "sourceDuty": {
          "requestedAirflowM3h": 60000,
          "requestedStaticPressurePa": 480,
          "airflowM3h": 61048,
          "staticPressurePa": 497,
          "dynamicPressurePa": 178,
          "totalPressurePa": 675,
          "outputPowerKw": 15.2,
          "totalEfficiencyPercent": 75.4,
          "outletVelocityMs": 17.2,
          "densityKgM3": 1.2,
          "temperatureC": 20,
          "altitudeM": 23,
          "octaveBandsHz": [
            63,
            125,
            250,
            500,
            1000,
            2000,
            4000,
            8000
          ],
          "inletLwaDbA": [
            67,
            84,
            96,
            100,
            100,
            97,
            91,
            82
          ],
          "inletLwaOverallDbA": 105,
          "inletLpa3mDbA": [
            46,
            63,
            75,
            79,
            79,
            76,
            70,
            61
          ],
          "inletLpa3mOverallDbA": 84
        }
      }
    }
  ],
  "contentTranslations": {
    "Short-cased axial smoke extract fan with adjustable-pitch blades and a hot-dip galvanised steel casing.": "Kanat açısı ayarlanabilen, sıcak daldırma galvaniz çelik gövdeli, kısa kasalı aksiyel duman tahliye fanı.",
    "Three-phase IE3 motor, IP55, class H insulation, suitable for inverter control.": "İnverter kontrolüne uygun, IP55 korumalı, H sınıfı yalıtımlı, trifaze IE3 motor.",
    "Horizontal or vertical installation for smoke extraction.": "Duman tahliyesi için yatay veya dikey montaj.",
    "Axial Smoke Extract Fans": "Aksiyel Duman Tahliye Fanları",
    "EasyVent duty point: 50,287 m³/h at 486 Pa static pressure (1.2 kg/m³).": "EasyVent çalışma noktası: 50.287 m³/h debide 486 Pa statik basınç (1,2 kg/m³).",
    "EasyVent duty point: 61,048 m³/h at 497 Pa static pressure (1.2 kg/m³).": "EasyVent çalışma noktası: 61.048 m³/h debide 497 Pa statik basınç (1,2 kg/m³).",
    "Price per fan includes one set of mounting feet, two counterflanges and four 150 kg steel spring vibration isolators.": "Her fanın fiyatına bir takım montaj ayağı, iki karşı flanş ve dört adet 150 kg kapasiteli çelik yaylı titreşim takozu dahildir."
  }
};
(function () {
  const data = window.VensisVentilationData;
  const addition = window.VensisThgtCatalogAddition;
  if (data.series.some(series => series.id === addition.series[0].id)) return;
  data.series.push(...addition.series);
  data.models.push(...addition.models);
  Object.assign(data.contentTranslations, addition.contentTranslations);
})();
