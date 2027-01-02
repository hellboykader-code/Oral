Pod::Spec.new do |s|
  s.name           = 'FideloClient'
  s.version        = '1.0.0'
  s.summary        = 'Espace client Fidelo (même écran que l’App Clip)'
  s.author         = 'AK DEV'
  s.homepage       = 'https://fidelo.site'
  s.license        = { :type => 'Proprietary' }
  s.platforms      = { :ios => '16.4' }
  s.swift_version  = '5.9'
  s.source         = { :path => '.' }
  s.static_framework = true
  s.dependency 'ExpoModulesCore'
  s.frameworks     = 'SwiftUI', 'PassKit'
  s.source_files   = '**/*.swift'
  s.pod_target_xcconfig = { 'DEFINES_MODULE' => 'YES', 'SWIFT_COMPILATION_MODE' => 'wholemodule' }
end
