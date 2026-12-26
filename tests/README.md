# Compatibility capability test

Run the lightweight test from the repository root:

```sh
php tests/CompatibilityTest.php
```

The test stubs the documented legacy Bit Form Pro class and WordPress hook
registration functions. It verifies that the adapter detects the documented
persistence method and, importantly, never reports native gateway registration
as available.

This is a unit-level capability test only. It does not replace installation
and end-to-end payment tests against real, licensed Bit Form and Bit Form Pro
releases. Add each tested core/Pro version pair to the compatibility matrix
only after those integration tests pass.
